<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_content', function (Blueprint $table) {
            $table->enum('type', ['note', 'video', 'flashcard', 'document'])->change();
            // Admin-authored PDF content — same shape as the student-facing documents table,
            // kept separate from it since this is curriculum material, not a student's own upload.
            $table->string('file_path')->nullable()->after('body');
            $table->string('original_filename')->nullable()->after('file_path');
            $table->unsignedBigInteger('size_bytes')->default(0)->after('original_filename');
        });
    }

    public function down(): void
    {
        Schema::table('learning_content', function (Blueprint $table) {
            $table->dropColumn(['file_path', 'original_filename', 'size_bytes']);
            $table->enum('type', ['note', 'video', 'flashcard'])->change();
        });
    }
};
