<?php

declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Conversation Message Model
 * 
 * Stores individual messages within a conversation for persistent context.
 * Supports token optimization through summarization and sliding window.
 * 
 * @property int $id
 * @property string $conversation_id
 * @property string $role (user, assistant, system, tool)
 * @property string $content Full message content
 * @property string|null $summary Compressed/summarized version
 * @property int $token_count Estimated token count
 * @property array|null $tool_calls Tool calls made in this message
 * @property array|null $metadata Additional metadata
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class ConversationMessage extends Model
{
    protected $table = 'conversation_messages';

    protected $fillable = [
        'conversation_id',
        'role',
        'content',
        'summary',
        'token_count',
        'tool_calls',
        'metadata',
    ];

    protected $casts = [
        'tool_calls' => 'array',
        'metadata' => 'array',
        'token_count' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the conversation this message belongs to
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id', 'conversation_id');
    }

    /**
     * Check if message has a summary
     */
    public function hasSummary(): bool
    {
        return !empty($this->summary);
    }

    /**
     * Get effective content (summary if exists, else full content)
     */
    public function getEffectiveContent(): string
    {
        return $this->summary ?? $this->content;
    }

    /**
     * Calculate token savings if using summary
     */
    public function getTokenSavings(): int
    {
        if (!$this->hasSummary()) {
            return 0;
        }

        // Estimate summary tokens (rough calculation)
        $summaryTokens = (int) ceil(strlen($this->summary) / 4);
        return max(0, $this->token_count - $summaryTokens);
    }

    /**
     * Scope for messages in a specific conversation
     */
    public function scopeForConversation($query, string $conversationId)
    {
        return $query->where('conversation_id', $conversationId);
    }

    /**
     * Scope for recent messages
     */
    public function scopeRecent($query, int $limit = 10)
    {
        return $query->orderBy('created_at', 'desc')->limit($limit);
    }

    /**
     * Scope for messages of specific role
     */
    public function scopeRole($query, string $role)
    {
        return $query->where('role', $role);
    }

    /**
     * Scope for messages exceeding token threshold
     */
    public function scopeExceedsTokens($query, int $threshold)
    {
        return $query->where('token_count', '>', $threshold);
    }
}
