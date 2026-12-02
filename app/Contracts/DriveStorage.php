<?php

namespace App\Contracts;

use App\Models\PhotoEditRequest;

interface DriveStorage
{
    /**
     * Periksa apakah kredensial Google Drive sudah siap digunakan.
     */
    public function isConfigured(): bool;

    /**
     * Buat atau ambil folder Google Drive khusus untuk satu request edit foto.
     *
     * @return array{folder_id: string, folder_url: string}
     */
    public function ensureRequestFolder(PhotoEditRequest $editRequest): array;

    /**
     * Unggah satu berkas dari disk lokal sementara ke folder Google Drive.
     *
     * @return array{file_id: string, file_url: string}
     */
    public function uploadFile(string $folderId, string $localDisk, string $localPath, string $fileName, string $mimeType): array;

    /**
     * Hapus berkas di Google Drive berdasarkan ID berkas.
     */
    public function deleteFile(string $fileId): void;
}
