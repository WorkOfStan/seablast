<?php

declare(strict_types=1);

namespace Seablast\Seablast\Admin;

/** Effective PHP settings for the current web request. */
final class UploadLimits
{
    /** Reserve space for multipart headers, the original cell value and the CSRF token. */
    private const MULTIPART_BYTES = 4096;

    public static function bytes(string $setting): int
    {
        if (!preg_match('/^(\d+)\s*([KMG]?)$/i', trim($setting), $parts)) {
            return PHP_INT_MAX;
        }
        $units = ['' => 1, 'K' => 1024, 'M' => 1048576, 'G' => 1073741824];
        $bytes = (int) $parts[1] * $units[strtoupper($parts[2])];
        return $bytes > 0 ? (int) min($bytes, PHP_INT_MAX) : PHP_INT_MAX;
    }

    public static function fileBytes(int $field, string $upload, string $post): int
    {
        $body = self::bytes($post);
        $available = $body === PHP_INT_MAX ? $body : max(0, $body - self::MULTIPART_BYTES);
        return min($field, self::bytes($upload), $available);
    }

    /** @param array<mixed> $server */
    public static function oversizedPost(array $server): bool
    {
        $length = $server['CONTENT_LENGTH'] ?? null;
        $uri = $server['REQUEST_URI'] ?? null;
        $type = $server['CONTENT_TYPE'] ?? null;
        return ($server['REQUEST_METHOD'] ?? null) === 'POST'
            && is_string($uri) && preg_match('~/api/sb/table-upload/?$~D', explode('?', $uri, 2)[0]) === 1
            && is_string($type) && strtolower(trim(explode(';', $type, 2)[0])) === 'multipart/form-data'
            && is_numeric($length) && (int) $length > self::bytes((string) ini_get('post_max_size'));
    }

    /** @param array<mixed> $server */
    public static function reference(array $server): string
    {
        $id = $server['HTTP_X_UPLOAD_ID'] ?? null;
        return is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id) === 1 ? $id : bin2hex(random_bytes(16));
    }
}
