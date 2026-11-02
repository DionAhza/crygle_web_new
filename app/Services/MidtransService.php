<?php

namespace App\Services;

use App\Models\Enrollment;
use Midtrans\Config;
use Midtrans\Snap;
use Midtrans\Transaction;
use Throwable;

class MidtransService
{
    public function configured(): bool
    {
        return filled(config('services.midtrans.server_key')) && filled(config('services.midtrans.client_key'));
    }

    public function clientKey(): ?string
    {
        return config('services.midtrans.client_key');
    }

    public function snapJsUrl(): string
    {
        return config('services.midtrans.is_production')
            ? 'https://app.midtrans.com/snap/snap.js'
            : 'https://app.sandbox.midtrans.com/snap/snap.js';
    }

    /** Order ID unik per percobaan bayar; id enrollment bisa dibaca kembali dari prefiks. */
    public function orderId(Enrollment $enrollment): string
    {
        return 'ENR-'.$enrollment->id.'-'.now()->timestamp;
    }

    public function enrollmentIdFromOrderId(string $orderId): ?int
    {
        return preg_match('/^ENR-(\d+)-\d+$/', $orderId, $m) ? (int) $m[1] : null;
    }

    public function grossAmount(Enrollment $enrollment): int
    {
        $price = (int) round((float) $enrollment->course->price);

        return max(0, $price - $this->discount($enrollment));
    }

    /** Diskon (rupiah) dari poin yang dipakai pada pendaftaran ini. */
    public function discount(Enrollment $enrollment): int
    {
        return app(PointService::class)->toRupiah((int) $enrollment->points_used);
    }

    /** Membuat Snap token untuk enrollment (memanggil API Midtrans). */
    public function createSnapToken(Enrollment $enrollment): string
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = (bool) config('services.midtrans.is_production');
        Config::$isSanitized = true;
        Config::$is3ds = true;

        $enrollment->loadMissing(['course', 'student']);

        $orderId = $this->orderId($enrollment);

        $token = Snap::getSnapToken([
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $this->grossAmount($enrollment),
            ],
            'item_details' => $this->itemDetails($enrollment),
            'customer_details' => [
                'first_name' => $enrollment->student->name,
                'email' => $enrollment->student->email,
            ],
        ]);

        // Simpan order terakhir agar status bisa dicek ke Midtrans tanpa menunggu webhook.
        $enrollment->update(['midtrans_order_id' => $orderId]);

        return $token;
    }

    /** Rincian item: harga kelas dan (bila ada) baris diskon poin bernilai negatif. */
    private function itemDetails(Enrollment $enrollment): array
    {
        $items = [[
            'id' => 'course-'.$enrollment->course_id,
            'price' => (int) round((float) $enrollment->course->price),
            'quantity' => 1,
            'name' => mb_substr($enrollment->course->title, 0, 50),
        ]];

        if ($this->discount($enrollment) > 0) {
            $items[] = ['id' => 'points', 'price' => -$this->discount($enrollment), 'quantity' => 1, 'name' => 'Diskon poin'];
        }

        return $items;
    }

    /**
     * Menyamakan status enrollment dengan Midtrans (tanpa webhook, jadi tetap jalan di localhost).
     * Mengembalikan true bila enrollment sudah lunas setelah pengecekan.
     */
    public function syncEnrollment(Enrollment $enrollment, ?string $orderId = null): bool
    {
        if ($enrollment->isPaid()) {
            return true;
        }
        if (! $this->configured()) {
            return false;
        }

        $orderId ??= $enrollment->midtrans_order_id;
        if (! $orderId || $this->enrollmentIdFromOrderId($orderId) !== $enrollment->id) {
            return false;
        }

        try {
            $status = $this->fetchStatus($orderId);
        } catch (Throwable $e) {
            report($e); // mis. order belum ada di Midtrans (404)

            return false;
        }

        if (($status['order_id'] ?? null) !== $orderId) {
            return false;
        }
        if ((int) round((float) ($status['gross_amount'] ?? 0)) !== $this->grossAmount($enrollment)) {
            return false;
        }

        $new = $this->mapStatus($status);
        if ($new !== 'pending') { // pending tidak menimpa status failed sebelumnya
            $enrollment->update(['payment_status' => $new]);
        }

        return $enrollment->isPaid();
    }

    /** @return array<string, mixed> status transaksi dari API Midtrans */
    public function fetchStatus(string $orderId): array
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = (bool) config('services.midtrans.is_production');

        return json_decode(json_encode(Transaction::status($orderId)), true) ?: [];
    }

    /** signature_key = SHA512(order_id + status_code + gross_amount + server_key) */
    public function validSignature(array $payload): bool
    {
        $serverKey = (string) config('services.midtrans.server_key');
        if ($serverKey === '' || empty($payload['signature_key'])) {
            return false;
        }

        $expected = hash('sha512',
            ($payload['order_id'] ?? '').($payload['status_code'] ?? '').($payload['gross_amount'] ?? '').$serverKey);

        return hash_equals($expected, (string) $payload['signature_key']);
    }

    /** Memetakan status transaksi Midtrans ke payment_status enrollment. */
    public function mapStatus(array $payload): string
    {
        return match ($payload['transaction_status'] ?? '') {
            'settlement' => 'paid',
            'capture' => ($payload['fraud_status'] ?? 'accept') === 'accept' ? 'paid' : 'pending',
            'deny', 'cancel', 'expire', 'failure' => 'failed',
            default => 'pending',
        };
    }
}
