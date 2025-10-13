<?php

declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Conversation Model
 * 
 * Tracks AI query conversations with persistent context, query history,
 * and optional vector store integration for schema-aware queries.
 * 
 * @property string $conversation_id Unique conversation identifier (UUID)
 * @property int $user_id User who owns this conversation
 * @property string $title Auto-generated or custom title
 * @property string|null $description Optional description
 * @property int $query_count Number of queries in this conversation
 * @property \Carbon\Carbon $last_activity_at Last query timestamp
 * @property array $metadata Additional conversation metadata
 * @property string|null $vector_store_id OpenAI vector store ID for schema search
 * @property string|null $schema_file_id OpenAI file ID of uploaded schema
 * @property \Carbon\Carbon|null $vector_store_created_at When vector store was created
 */
class Conversation extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'db_tool_conversations';

    protected $fillable = [
        'conversation_id',
        'user_id',
        'title',
        'description',
        'query_count',
        'last_activity_at',
        'metadata',
        'vector_store_id',
        'schema_file_id',
        'vector_store_created_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'query_count' => 'integer',
        'last_activity_at' => 'datetime',
        'vector_store_created_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];



    /**
     * Get the user who owns this conversation
     */
    public function user(): BelongsTo
    {
        $userModel = config('auth.providers.users.model', 'App\\Models\\User');
        
        return $this->belongsTo($userModel);
    }

    /**
     * Auto-generate title from first query if not set
     */
    public function generateTitle(string $firstQuery): void
    {
        if (!$this->title) {
            $this->title = \Illuminate\Support\Str::limit($firstQuery, 60, '...');
            $this->save();
        }
    }

    /**
     * Update activity timestamp
     */
    public function touch($attribute = null): bool
    {
        $this->last_activity_at = now();
        return parent::touch($attribute);
    }

    /**
     * Increment query count
     */
    public function incrementQueryCount(): void
    {
        $this->increment('query_count');
        $this->touch();
    }

    /**
     * Scope for user's conversations
     */
    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope for recent conversations
     */
    public function scopeRecent($query, int $limit = 10)
    {
        return $query->orderBy('last_activity_at', 'desc')->limit($limit);
    }

    /**
     * Check if vector store is enabled for this conversation
     */
    public function hasVectorStore(): bool
    {
        return !empty($this->vector_store_id);
    }

}
