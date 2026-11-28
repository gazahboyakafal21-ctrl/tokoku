<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_attachments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_order_id')
                ->constrained('service_orders')
                ->restrictOnDelete();

            $table->foreignId('uploaded_by')
                ->constrained('users')
                ->restrictOnDelete();

            // Penyimpanan lampiran secara private
            $table->string('storage_disk', 50)->default('private');
            $table->string('file_path', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('file_size');

            $table->char('checksum_sha256', 64)->nullable();

            // Jenis lampiran: brief, reference, evidence, dan lainnya
            $table->string('attachment_type', 30)
                ->default('reference');

            $table->timestamps();

            $table->index(
                ['service_order_id', 'attachment_type'],
                'service_attachments_order_type_index'
            );

            $table->index(
                ['service_order_id', 'created_at'],
                'service_attachments_order_created_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_attachments');
    }
};
