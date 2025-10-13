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
        Schema::create('db_tool_conversations', function (Blueprint $table) {
            $table->id();
            $table->uuid('conversation_id')->unique()->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('title');
            $table->text('description')->nullable();
            $table->integer('query_count')->default(0);
            $table->timestamp('last_activity_at')->useCurrent();
            $table->json('metadata')->nullable();
            
            // Vector store integration for schema-aware queries
            $table->string('vector_store_id')->nullable();
            $table->string('schema_file_id')->nullable();
            $table->timestamp('vector_store_created_at')->nullable();
            
            $table->timestamps();
            $table->softDeletes();
            
            // Foreign key to users table (if exists)
            // Commented out to avoid migration issues if users table doesn't exist yet
            // $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('db_tool_conversations');
    }
};
