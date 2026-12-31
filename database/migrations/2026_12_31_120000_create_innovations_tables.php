<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('innovations')) {
            Schema::create('innovations', function (Blueprint $table) {
                $table->id();
                $table->string('slug')->unique();
                $table->string('title');
                $table->string('short_name')->nullable();
                $table->string('innovation_type', 50)->nullable()->index();
                $table->text('summary')->nullable();
                $table->longText('description')->nullable();
                // ISO-8601 partial date: 'YYYY', 'YYYY-MM', atau 'YYYY-MM-DD' (1 kolom tunggal 3NF + B-Tree index)
                $table->string('launch_date', 10)->nullable()->index();
                $table->text('issues')->nullable();
                $table->text('notes')->nullable();
                $table->string('pic_name')->nullable();
                $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
                $table->foreignId('sub_unit_id')->nullable()->constrained('sub_units')->nullOnDelete();
                $table->string('operational_status', 30)->default('aktif')->index();
                $table->string('external_url')->nullable();
                $table->string('logo_path')->nullable();
                $table->string('banner_path')->nullable();
                $table->boolean('is_published')->default(false)->index();
                $table->boolean('is_featured')->default(false)->index();
                $table->boolean('show_issues_publicly')->default(false);
                $table->integer('display_order')->default(0)->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('innovation_media')) {
            Schema::create('innovation_media', function (Blueprint $table) {
                $table->id();
                $table->foreignId('innovation_id')->constrained('innovations')->cascadeOnDelete();
                $table->string('media_role', 30)->default('gallery')->index();
                $table->string('file_path');
                $table->string('original_filename')->nullable();
                $table->unsignedBigInteger('file_size')->default(0);
                $table->string('mime_type', 100)->nullable();
                $table->string('caption')->nullable();
                $table->string('alt_text')->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_public')->default(true)->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('innovation_collaborations')) {
            Schema::create('innovation_collaborations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('innovation_id')->constrained('innovations')->cascadeOnDelete();
                $table->string('collaboration_type', 30)->default('integrasi')->index();
                $table->string('title');
                $table->string('partner_name')->nullable();
                $table->text('description')->nullable();
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('innovation_documents')) {
            Schema::create('innovation_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('innovation_id')->constrained('innovations')->cascadeOnDelete();
                $table->string('title');
                $table->string('document_number', 150)->nullable();
                $table->date('document_date')->nullable();
                $table->string('file_path');
                $table->string('original_filename')->nullable();
                $table->unsignedBigInteger('file_size')->default(0);
                $table->string('mime_type', 100)->default('application/pdf');
                $table->boolean('is_public')->default(false)->index();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // Pastikan tabel pivot bersih bila sebelumnya gagal di tengah pembuatan constraint FK MySQL
        Schema::dropIfExists('innovation_collaboration_document');

        Schema::create('innovation_collaboration_document', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('innovation_collaboration_id');
            $table->unsignedBigInteger('innovation_document_id');
            $table->timestamps();

            $table->foreign('innovation_collaboration_id', 'fk_innov_collab_doc_collab')
                ->references('id')
                ->on('innovation_collaborations')
                ->cascadeOnDelete();

            $table->foreign('innovation_document_id', 'fk_innov_collab_doc_doc')
                ->references('id')
                ->on('innovation_documents')
                ->cascadeOnDelete();

            $table->unique(
                ['innovation_collaboration_id', 'innovation_document_id'],
                'innovation_collab_doc_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('innovation_collaboration_document');
        Schema::dropIfExists('innovation_documents');
        Schema::dropIfExists('innovation_collaborations');
        Schema::dropIfExists('innovation_media');
        Schema::dropIfExists('innovations');
    }
};
