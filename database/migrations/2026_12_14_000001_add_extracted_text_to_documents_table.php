<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            // Plain text pulled from the PDF on upload, so Pilot can read it without re-parsing
            // the file on every AI request. Null if extraction failed or the doc is a typed_note
            // (which already has its text in `body`).
            $table->longText('extracted_text')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('extracted_text');
        });
    }
};
