<?php

namespace App\Libraries;

class PriceAuthService
{
    private const TABLE = 'price_override_settings';
    public const ALLOWED_INTERVALS = [30, 60, 120, 300];

    public function getSettings(): array
    {
        $db = \Config\Database::connect();
        $row = $db->table(self::TABLE)->orderBy('id', 'ASC')->get()->getRowArray();
        if ($row) {
            return $row;
        }

        $init = [
            'mode' => 'manual',
            'manual_code' => $this->randomSixDigits(),
            'totp_secret' => bin2hex(random_bytes(16)),
            'totp_interval' => 60,
            'updated_by' => null,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $db->table(self::TABLE)->insert($init);
        return $db->table(self::TABLE)->orderBy('id', 'ASC')->get()->getRowArray() ?? $init;
    }

    public function getCurrentInfo(): array
    {
        $s = $this->getSettings();
        $mode = ($s['mode'] ?? 'manual') === 'auto' ? 'auto' : 'manual';
        $interval = in_array((int) ($s['totp_interval'] ?? 60), self::ALLOWED_INTERVALS, true)
            ? (int) $s['totp_interval']
            : 60;

        if ($mode === 'auto') {
            $now = time();
            $slice = (int) floor($now / $interval);
            $remaining = $interval - ($now % $interval);
            $code = $this->computeTotp((string) $s['totp_secret'], $slice);
        } else {
            $remaining = null;
            $code = (string) $s['manual_code'];
        }

        return [
            'mode' => $mode,
            'code' => $code,
            'interval' => $interval,
            'remaining_seconds' => $remaining,
            'updated_at' => $s['updated_at'] ?? null,
        ];
    }

    public function verifyCode(string $inputCode): bool
    {
        $input = trim($inputCode);
        if (! preg_match('/^\d{6}$/', $input)) {
            return false;
        }

        $s = $this->getSettings();
        $mode = ($s['mode'] ?? 'manual') === 'auto' ? 'auto' : 'manual';

        if ($mode === 'manual') {
            return hash_equals((string) $s['manual_code'], $input);
        }

        $interval = in_array((int) ($s['totp_interval'] ?? 60), self::ALLOWED_INTERVALS, true)
            ? (int) $s['totp_interval']
            : 60;
        $now = time();
        $slice = (int) floor($now / $interval);
        $secret = (string) $s['totp_secret'];

        if (hash_equals($this->computeTotp($secret, $slice), $input)) {
            return true;
        }

        // Beri masa tenggang 15 detik setelah pergantian kode 2FA agar staff sempat submit
        if (($now % $interval) <= 15 && hash_equals($this->computeTotp($secret, $slice - 1), $input)) {
            return true;
        }

        return false;
    }

    public function regenerateManual(int $userId): string
    {
        $s = $this->getSettings();
        $newCode = $this->randomSixDigits();
        \Config\Database::connect()->table(self::TABLE)
            ->where('id', $s['id'])
            ->update([
                'manual_code' => $newCode,
                'updated_by' => $userId,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        return $newCode;
    }

    public function regenerateSecret(int $userId): string
    {
        $s = $this->getSettings();
        $newSecret = bin2hex(random_bytes(16));
        \Config\Database::connect()->table(self::TABLE)
            ->where('id', $s['id'])
            ->update([
                'totp_secret' => $newSecret,
                'updated_by' => $userId,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        $info = $this->getCurrentInfo();
        return $info['code'];
    }

    public function updateConfig(string $mode, int $interval, int $userId): void
    {
        $s = $this->getSettings();
        $cleanMode = $mode === 'auto' ? 'auto' : 'manual';
        $cleanInterval = in_array($interval, self::ALLOWED_INTERVALS, true) ? $interval : 60;

        \Config\Database::connect()->table(self::TABLE)
            ->where('id', $s['id'])
            ->update([
                'mode' => $cleanMode,
                'totp_interval' => $cleanInterval,
                'updated_by' => $userId,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    private function randomSixDigits(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function computeTotp(string $secret, int $timeSlice): string
    {
        $counter = pack('N*', 0) . pack('N*', $timeSlice);
        $hash = hash_hmac('sha1', $counter, $secret, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $binary = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );
        return str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);
    }
}
