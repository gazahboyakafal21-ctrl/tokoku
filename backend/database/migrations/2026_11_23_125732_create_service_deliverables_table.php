<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_deliverables', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_order_id')
                ->constrained('service_orders')
                ->restrictOnDelete();

            $table->foreignId('uploaded_by')
                ->constrained('users')
                ->restrictOnDelete();

            // Lokasi penyimpanan file asli yang bersifat private
            $table->string('storage_disk', 50)->default('private');
            $table->string('file_path', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('file_size');

            // Pemeriksaan integritas file
            $table->char('checksum_sha256', 64)->nullable();

            // Versi hasil pekerjaan
            $table->unsignedInteger('version')->default(1);

            // Preview terpisah yang telah diberi watermark
            $table->string('preview_path', 500)->nullable();
            $table->timestamp('preview_generated_at')->nullable();

            $table->string('status', 30)->default('uploaded');

            $table->timestamp('uploaded_at')->nullable();
            $table->timestamp('released_at')->nullable();

            $table->timestamps();

            $table->index(
                ['service_order_id', 'status'],
                'service_deliverables_order_status_index'
            );

            $table->index(
                ['service_order_id', 'version'],
                'service_deliverables_order_version_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_deliverables');
    }
};
