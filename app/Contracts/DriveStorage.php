<?php

namespace App\Contracts;

use App\Models\Booking;
use App\Models\PhotoEditRequest;

interface DriveStorage
{
    /**
     * Periksa apakah kredensial Google Drive sudah siap digunakan.
     */
    public function isConfigured(): bool;

    /**
     * Ambil ID folder induk untuk hasil edit foto.
     */
    public function getEditedFolderId(): string;

    /**
     * Ambil ID folder induk private untuk seluruh foto mentah studio.
     */
    public function getRawFolderId(): string;

    /**
     * Buat atau ambil folder private bertingkat untuk foto mentah client:
     * Folder Raw Induk -> {Nama Room} -> {DD-MM-YYYY} -> {Nama Client} - {Kode Booking}.
     *
     * @return array{folder_id: string, folder_url: string}
     */
    public function ensureBookingRawFolder(Booking $booking): array;

    /**
     * Buat atau ambil folder Google Drive khusus untuk satu request edit foto (izin baca via link).
     *
     * @return array{folder_id: string, folder_url: string}
     */
    public function ensureRequestFolder(PhotoEditRequest $editRequest): array;

    /**
     * Ambil daftar file gambar dari sebuah folder Google Drive.
     *
     * @return list<array{id: string, name: string, mime_type: string, thumbnail_link: ?string, created_time: ?string}>
     */
    public function listFolderImages(string $folderId, bool $forceRefresh = false): array;

    /**
     * Ambil byte thumbnail gambar secara aman setelah memastikan file berada di folder yang diizinkan.
     *
     * @return array{body: string, content_type: string}|null
     */
    public function fetchImageThumbnail(string $fileId, string $expectedFolderId): ?array;

    /**
     * Unduh berkas gambar asli dari folder raw untuk kebutuhan editor admin.
     *
     * @return array{body: string, content_type: string, name: string}|null
     */
    public function downloadFolderFile(string $fileId, string $expectedFolderId): ?array;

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
