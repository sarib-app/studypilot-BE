<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Unused in the MVP — a nullable organization_id on users (next migration) lets a future
     * school/college tier attach existing accounts retroactively, with no core-table rebuild.
     */
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type')->nullable();
            $table->string('region')->nullable();
            $table->string('admin_contact')->nullable();
            $table->string('billing_arrangement')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
