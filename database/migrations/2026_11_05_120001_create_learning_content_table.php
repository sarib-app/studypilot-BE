<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_content', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['note', 'video', 'flashcard']);
            $table->string('title');
            // note: markdown/plain body. video: external url. flashcard: front, held in `title`,
            // with the back here — kept schema-light since the MVP has exactly these three shapes.
            $table->text('body')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_content');
    }
};
