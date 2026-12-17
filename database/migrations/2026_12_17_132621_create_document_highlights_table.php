<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_highlights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('page_number');
            $table->text('text');
            // Array of {x, y, width, height} fractions (0-1) of the page's rendered width/height —
            // resolution-independent, so a highlight redraws correctly at any zoom/screen size.
            $table->json('rects');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_highlights');
    }
};
