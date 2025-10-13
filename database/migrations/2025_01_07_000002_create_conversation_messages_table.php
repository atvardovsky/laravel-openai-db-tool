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
        Schema::create('conversation_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('conversation_id')->index();
            $table->enum('role', ['user', 'assistant', 'system', 'tool'])->index();
            $table->text('content');
            $table->text('summary')->nullable()->comment('Compressed/summarized version for token optimization');
            $table->integer('token_count')->default(0);
            $table->json('tool_calls')->nullable()->comment('Tool calls made in this message');
            $table->json('metadata')->nullable()->comment('Additional message metadata');
            $table->timestamps();
            
            // Foreign key to conversations table
            $table->foreign('conversation_id')
                ->references('conversation_id')
                ->on('db_tool_conversations')
                ->onDelete('cascade');
            
            // Index for efficient queries
            $table->index(['conversation_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('conversation_messages');
    }
};
