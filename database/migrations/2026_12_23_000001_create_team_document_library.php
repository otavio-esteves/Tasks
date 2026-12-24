<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_folders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('document_folders')->cascadeOnDelete();
            $table->string('name', 120);
            $table->timestamps();
            $table->index(['team_id', 'parent_id', 'name']);
        });

        Schema::create('team_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('folder_id')->nullable()->constrained('document_folders')->cascadeOnDelete();
            $table->string('name');
            $table->string('path')->unique();
            $table->unsignedBigInteger('size');
            $table->timestamps();
            $table->index(['team_id', 'folder_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_documents');
        Schema::dropIfExists('document_folders');
    }
};
