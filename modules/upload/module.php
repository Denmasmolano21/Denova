<?php

declare(strict_types=1);

/**
 * DENOVA File Upload Module
 * Enforces extension allowlist, real MIME detection via finfo, size caps, and random filenames.
 */

if (!function_exists('DenovaUploadConfigStore')) {
    /**
     * @param array<string, mixed>|null $overrides
     * @return array<string, mixed>
     */
    function DenovaUploadConfigStore(?array $overrides = null, bool $reset = false): array
    {
        static $defaults = [
            'directory' => null,
            'max_bytes' => 5242880, // 5 MB
            'allowed_extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'txt'],
            'allowed_mimes' => [
                'jpg' => ['image/jpeg'],
                'jpeg' => ['image/jpeg'],
                'png' => ['image/png'],
                'gif' => ['image/gif'],
                'webp' => ['image/webp'],
                'pdf' => ['application/pdf'],
                'txt' => ['text/plain'],
            ],
            'create_dir' => true,
            'is_uploaded_check' => true,
        ];

        static $config = null;

        if ($config === null || $reset) {
            $config = $defaults;
        }

        if ($overrides !== null) {
            $config = array_replace($config, $overrides);
        }

        return $config;
    }
}

if (!function_exists('UploadConfigure')) {
    /**
     * Configure default upload directory, size limit, and allowed file types.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    function UploadConfigure(array $config): array
    {
        return DenovaUploadConfigStore($config);
    }
}

if (!function_exists('UploadErrorMessage')) {
    function UploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas maksimum server.',
            UPLOAD_ERR_PARTIAL => 'File hanya terunggah sebagian. Silakan coba lagi.',
            UPLOAD_ERR_NO_FILE => 'Tidak ada file yang dipilih.',
            UPLOAD_ERR_NO_TMP_DIR => 'Direktori sementara server tidak tersedia.',
            UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file ke penyimpanan server.',
            UPLOAD_ERR_EXTENSION => 'Unggahan file dihentikan oleh ekstensi PHP.',
            default => "Terjadi kesalahan unggahan (kode {$code}).",
        };
    }
}

if (!function_exists('UploadValidate')) {
    /**
     * Validate a file entry from $_FILES against size, extension, and actual MIME type.
     *
     * @param array<string, mixed> $file
     * @param array<string, mixed> $options
     * @return array{valid: bool, error: ?string, extension: ?string, mime: ?string, size: int, original_name: string}
     */
    function UploadValidate(array $file, array $options = []): array
    {
        $cfg = array_replace(DenovaUploadConfigStore(), $options);
        $originalName = (string) ($file['name'] ?? '');
        $tmpName = (string) ($file['tmp_name'] ?? '');
        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        $size = (int) ($file['size'] ?? 0);

        $fail = static fn (string $message): array => [
            'valid' => false,
            'error' => $message,
            'extension' => null,
            'mime' => null,
            'size' => $size,
            'original_name' => $originalName,
        ];

        if ($errorCode !== UPLOAD_ERR_OK) {
            return $fail(UploadErrorMessage($errorCode));
        }

        if ($tmpName === '' || !is_file($tmpName)) {
            return $fail('File sementara unggahan tidak ditemukan.');
        }

        if ((bool) $cfg['is_uploaded_check'] && !is_uploaded_file($tmpName)) {
            return $fail('File bukan berasal dari unggahan HTTP yang sah.');
        }

        $actualSize = filesize($tmpName);
        if ($actualSize === false || $actualSize <= 0) {
            return $fail('File kosong atau tidak dapat dibaca.');
        }
        $size = $actualSize;

        $maxBytes = (int) $cfg['max_bytes'];
        if ($maxBytes > 0 && $size > $maxBytes) {
            $maxMb = round($maxBytes / 1048576, 2);
            return $fail("Ukuran file melebihi batas {$maxMb} MB.");
        }

        $cleanName = basename($originalName);
        $extension = strtolower((string) pathinfo($cleanName, PATHINFO_EXTENSION));

        // Explicit denylist for executable or active web content regardless of configuration mistakes
        $dangerousExtensions = [
            'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar',
            'htaccess', 'htpasswd', 'sh', 'bash', 'exe', 'bat', 'cmd', 'svg',
            'html', 'htm', 'js', 'mjs',
        ];
        if ($extension === '' || in_array($extension, $dangerousExtensions, true)) {
            return $fail("Ekstensi file '.{$extension}' tidak diizinkan.");
        }

        $allowedExtensions = array_map('strtolower', (array) $cfg['allowed_extensions']);
        if (!in_array($extension, $allowedExtensions, true)) {
            return $fail('Tipe file tidak diizinkan. Format yang didukung: ' . implode(', ', $allowedExtensions) . '.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($tmpName);
        if (!is_string($detectedMime) || $detectedMime === '') {
            return $fail('Gagal mendeteksi tipe MIME file.');
        }

        $allowedMimes = (array) $cfg['allowed_mimes'];
        if (array_key_exists($extension, $allowedMimes)) {
            $expected = array_map('strtolower', (array) $allowedMimes[$extension]);
            if (!in_array(strtolower($detectedMime), $expected, true)) {
                return $fail("Isi file ({$detectedMime}) tidak sesuai dengan ekstensi '.{$extension}'.");
            }
        } elseif ($allowedMimes !== [] && !array_is_list($allowedMimes)) {
            return $fail("Tipe MIME untuk ekstensi '.{$extension}' belum terdaftar.");
        } elseif ($allowedMimes !== []) {
            $flatAllowed = array_map('strtolower', $allowedMimes);
            if (!in_array(strtolower($detectedMime), $flatAllowed, true)) {
                return $fail("Tipe MIME '{$detectedMime}' tidak diizinkan.");
            }
        }

        return [
            'valid' => true,
            'error' => null,
            'extension' => $extension,
            'mime' => $detectedMime,
            'size' => $size,
            'original_name' => $cleanName,
        ];
    }
}

if (!function_exists('UploadStore')) {
    /**
     * Validate and store an uploaded file using a cryptographically random safe filename.
     *
     * @param array<string, mixed> $file
     * @param array<string, mixed> $options
     * @return array{ok: bool, error: ?string, filename: ?string, path: ?string, original_name: ?string, extension: ?string, mime: ?string, size: int}
     */
    function UploadStore(array $file, array $options = []): array
    {
        $cfg = array_replace(DenovaUploadConfigStore(), $options);
        $validation = UploadValidate($file, $cfg);

        if (!$validation['valid']) {
            return [
                'ok' => false,
                'error' => $validation['error'],
                'filename' => null,
                'path' => null,
                'original_name' => $validation['original_name'],
                'extension' => null,
                'mime' => null,
                'size' => $validation['size'],
            ];
        }

        $targetDir = $cfg['directory'] ?? ((string) DenovaConfig('app.base_path') . '/storage/uploads');
        $targetDir = rtrim((string) $targetDir, DIRECTORY_SEPARATOR);

        if (!is_dir($targetDir)) {
            if (!(bool) $cfg['create_dir']) {
                return [
                    'ok' => false,
                    'error' => "Direktori upload tidak ditemukan: {$targetDir}",
                    'filename' => null,
                    'path' => null,
                    'original_name' => $validation['original_name'],
                    'extension' => $validation['extension'],
                    'mime' => $validation['mime'],
                    'size' => $validation['size'],
                ];
            }
            if (!mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
                return [
                    'ok' => false,
                    'error' => "Gagal membuat direktori upload: {$targetDir}",
                    'filename' => null,
                    'path' => null,
                    'original_name' => $validation['original_name'],
                    'extension' => $validation['extension'],
                    'mime' => $validation['mime'],
                    'size' => $validation['size'],
                ];
            }
        }

        $realDir = realpath($targetDir);
        if ($realDir === false) {
            return [
                'ok' => false,
                'error' => 'Direktori upload tidak valid.',
                'filename' => null,
                'path' => null,
                'original_name' => $validation['original_name'],
                'extension' => $validation['extension'],
                'mime' => $validation['mime'],
                'size' => $validation['size'],
            ];
        }

        $extension = (string) $validation['extension'];
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $destination = $realDir . DIRECTORY_SEPARATOR . $filename;
        $tmpName = (string) $file['tmp_name'];

        $moved = (bool) $cfg['is_uploaded_check']
            ? move_uploaded_file($tmpName, $destination)
            : copy($tmpName, $destination);

        if (!$moved) {
            return [
                'ok' => false,
                'error' => 'Gagal menyimpan file ke direktori tujuan.',
                'filename' => null,
                'path' => null,
                'original_name' => $validation['original_name'],
                'extension' => $extension,
                'mime' => $validation['mime'],
                'size' => $validation['size'],
            ];
        }

        @chmod($destination, 0644);

        return [
            'ok' => true,
            'error' => null,
            'filename' => $filename,
            'path' => $destination,
            'original_name' => $validation['original_name'],
            'extension' => $extension,
            'mime' => $validation['mime'],
            'size' => $validation['size'],
        ];
    }
}

if (!function_exists('UploadDelete')) {
    /**
     * Safely delete a stored file by basename only (blocks path traversal).
     */
    function UploadDelete(string $filename, ?string $directory = null): bool
    {
        if ($filename === '' || str_contains($filename, '/') || str_contains($filename, '\\') || str_contains($filename, '..')) {
            throw new InvalidArgumentException("Invalid upload filename: '{$filename}'.");
        }

        $cfg = DenovaUploadConfigStore();
        $targetDir = $directory ?? $cfg['directory'] ?? ((string) DenovaConfig('app.base_path') . '/storage/uploads');
        $realDir = realpath((string) $targetDir);
        if ($realDir === false) {
            return false;
        }

        $fullPath = $realDir . DIRECTORY_SEPARATOR . $filename;
        $realFile = realpath($fullPath);
        if ($realFile === false || !str_starts_with($realFile, $realDir . DIRECTORY_SEPARATOR)) {
            return false;
        }

        return is_file($realFile) ? unlink($realFile) : false;
    }
}
