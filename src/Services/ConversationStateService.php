<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Services;

use Atvardovsky\LaravelOpenAIDBTool\Models\Conversation;
use Atvardovsky\LaravelOpenAIDBTool\Models\ConversationMessage;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Conversation State Management Service
 * 
 * Manages conversation context with hybrid storage: database for persistence,
 * cache for performance. Integrates token counting and summarization for
 * optimal context window management.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Services
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @api
 * @group Conversation Management
 */
class ConversationStateService
{
    /**
     * Maximum number of conversation entries to keep in memory
     * Can be overridden by config: memory.max_conversation_length
     */
    private const MAX_CONVERSATION_ENTRIES = 50;

    /**
     * Configuration array
     * 
     * @var array<string, mixed>
     */
    private array $config;

    private TokenCountingService $tokenCounter;
    private ConversationSummarizationService $summarizer;

    /**
     * Initialize conversation state service
     * 
     * @param array<string, mixed> $config Memory and cleanup configuration
     */
    public function __construct(
        array $config = [],
        ?TokenCountingService $tokenCounter = null,
        ?ConversationSummarizationService $summarizer = null
    ) {
        $this->config = $config ?: config('db_tool.memory', []);
        $this->tokenCounter = $tokenCounter ?? app(TokenCountingService::class);
        $this->summarizer = $summarizer ?? app(ConversationSummarizationService::class);
    }

    /**
     * Store user message to database
     * 
     * @param string $conversationId Conversation UUID
     * @param string $content Message content
     * @param int|null $userId User ID
     * @return void
     */
    public function storeUserMessage(string $conversationId, string $content, ?int $userId = null): void
    {
        if (!class_exists(ConversationMessage::class)) {
            return;
        }

        // Ensure conversation exists before storing message
        if ($userId !== null) {
            $this->persistConversation($conversationId, $userId, $content);
        }

        $tokenCount = $this->tokenCounter->countTokens($content);
        
        ConversationMessage::create([
            'conversation_id' => $conversationId,
            'role' => 'user',
            'content' => $content,
            'token_count' => $tokenCount,
        ]);
    }

    /**
     * Store assistant response to database
     * 
     * @param string $conversationId Conversation UUID
     * @param string $content Response content
     * @param array<string, mixed>|null $toolCalls Tool calls made
     * @return void
     */
    public function storeAssistantMessage(
        string $conversationId,
        string $content,
        ?array $toolCalls = null
    ): void {
        if (!class_exists(ConversationMessage::class)) {
            return;
        }

        $tokenCount = $this->tokenCounter->countTokens($content);
        
        // Generate summary if content is too long
        $summary = null;
        if ($tokenCount > 500) {
            $summary = $this->summarizer->summarizeContent($content, 200);
        }

        ConversationMessage::create([
            'conversation_id' => $conversationId,
            'role' => 'assistant',
            'content' => $content,
            'summary' => $summary,
            'token_count' => $tokenCount,
            'tool_calls' => $toolCalls,
        ]);
    }

    /**
     * Store query result with reference for future use
     * 
     * @param array<string, mixed> $result Full query result
     * @param array<string, mixed> $params Original query parameters
     * @param string $conversationId Conversation identifier
     * @param int|null $userId User ID for conversation persistence
     * @param string|null $firstQuery First query text for auto-title generation
     * @return string Reference ID for the stored result
     */
    public function storeQueryResult(array $result, array $params, string $conversationId, ?int $userId = null, ?string $firstQuery = null): string
    {
        $resultRef = 'qr_' . Str::random(8);
        
        $storedData = [
            'result' => $result,
            'params' => $params,
            'summary' => $this->generateResultSummary($result, $params),
            'stored_at' => now()->toISOString(),
            'conversation_id' => $conversationId
        ];

        // Use configurable TTL based on data sensitivity
        $ttl = $this->getResultTTL($result);
        Cache::put("result_{$resultRef}", $storedData, $ttl);
        
        // Update conversation history in cache (legacy support)
        $this->updateConversationHistory($conversationId, $resultRef, $params, $result);

        // Persist conversation to database if user ID provided
        if ($userId !== null) {
            $this->persistConversation($conversationId, $userId, $firstQuery);
        }

        return $resultRef;
    }

    /**
     * Persist conversation to database
     * 
     * @param string $conversationId Conversation UUID
     * @param int $userId User ID
     * @param string|null $firstQuery First query for auto-title
     * @return void
     */
    private function persistConversation(string $conversationId, int $userId, ?string $firstQuery = null): void
    {
        // Check if Conversation model exists (from this package)
        if (!class_exists('Atvardovsky\LaravelOpenAIDBTool\Models\Conversation')) {
            return;
        }

        $conversationModel = \Atvardovsky\LaravelOpenAIDBTool\Models\Conversation::class;
        
        // Generate title from first query or use default
        $title = $firstQuery ? Str::limit($firstQuery, 60, '...') : 'New Conversation';
        
        $conversation = $conversationModel::firstOrCreate(
            ['conversation_id' => $conversationId],
            [
                'user_id' => $userId,
                'title' => $title,
                'query_count' => 0,
                'last_activity_at' => now(),
            ]
        );

        // Update activity and increment count
        $conversation->incrementQueryCount();
    }

    /**
     * Retrieve stored query result by reference
     * 
     * @param string $resultRef Reference ID
     * @return array<string, mixed>|null Stored result data or null if not found
     */
    public function getQueryResult(string $resultRef): ?array
    {
        return Cache::get("result_{$resultRef}");
    }

    /**
     * Generate compressed summary of query result
     * 
     * @param array<string, mixed> $result Query result
     * @param array<string, mixed> $params Query parameters
     * @return array<string, mixed> Compressed summary
     */
    public function generateResultSummary(array $result, array $params): array
    {
        return [
            'model' => $params['model'],
            'row_count' => $result['tech']['row_count'] ?? 0,
            'key_fields' => $params['select'] ?? ['*'],
            'filters_applied' => count($params['where'] ?? []),
            'ordered_by' => $params['order']['field'] ?? null,
            'answer_summary' => $result['answer'] ?? '',
            'has_more_data' => ($result['tech']['truncated'] ?? false),
            'privacy_level' => $this->assessPrivacyLevel($result),
            'execution_time' => $result['tech']['exec_ms'] ?? 0,
            'original_query' => $params['first_query'] ?? null  // Store user's original question
        ];
    }

    /**
     * Get conversation messages with token optimization
     * Uses sliding window approach: recent messages + summarized history
     * 
     * @param string $conversationId Conversation UUID
     * @param int $tokenLimit Token budget for messages
     * @param int $keepRecentCount Number of recent messages to keep intact
     * @param string $model Model name for token counting
     * @return array<string, mixed> Optimized messages for AI
     */
    public function getOptimizedMessages(
        string $conversationId,
        int $tokenLimit = 4000,
        int $keepRecentCount = 10,
        string $model = 'gpt-4'
    ): array {
        if (!class_exists(ConversationMessage::class)) {
            return []; // No conversation messages available
        }

        // Get all messages from DB
        $allMessages = ConversationMessage::forConversation($conversationId)
            ->orderBy('created_at', 'asc')
            ->get();

        if ($allMessages->isEmpty()) {
            return [];
        }

        $totalMessages = $allMessages->count();
        
        // If messages within limit, return all
        if ($totalMessages <= $keepRecentCount) {
            return $this->formatMessagesForAI($allMessages);
        }

        // Get recent messages
        $recentMessages = $allMessages->slice(-$keepRecentCount);
        $recentTokens = $recentMessages->sum('token_count');

        // Check if we need summarization
        if ($recentTokens > $tokenLimit) {
            // Even recent messages exceed limit, use more aggressive summarization
            return $this->getAggressivelySummarizedMessages($allMessages, $tokenLimit, $model);
        }

        // Get older messages to summarize
        $olderMessages = $allMessages->slice(0, -$keepRecentCount);
        
        if ($olderMessages->isEmpty()) {
            return $this->formatMessagesForAI($recentMessages);
        }

        // Summarize older messages
        $summary = $this->summarizer->summarizeMessages(
            $this->formatMessagesForAI($olderMessages),
            'gpt-3.5-turbo'
        );

        // Build result with summary + recent messages
        $result = [
            [
                'role' => 'system',
                'content' => "Previous conversation summary:\n{$summary}"
            ]
        ];

        foreach ($recentMessages as $message) {
            $result[] = [
                'role' => $message->role,
                'content' => $message->content
            ];
        }

        return $result;
    }

    /**
     * Get conversation context (backward compatible - now uses DB)
     * 
     * @deprecated Use getOptimizedMessages() for new code
     */
    public function getConversationContext(string $conversationId, int $maxEntries = 5): array
    {
        // Return basic context from database
        if (!class_exists('Atvardovsky\LaravelOpenAIDBTool\Models\Conversation')) {
            return [
                'conversation_id' => $conversationId,
                'total_queries' => 0,
                'recent_queries' => [],
                'available_references' => []
            ];
        }

        $conversation = \Atvardovsky\LaravelOpenAIDBTool\Models\Conversation::where('conversation_id', $conversationId)->first();
        
        if (!$conversation) {
            return [
                'conversation_id' => $conversationId,
                'total_queries' => 0,
                'recent_queries' => [],
                'available_references' => []
            ];
        }

        // Get cached conversation history for backward compatibility
        $history = Cache::get("conv_history_{$conversationId}", []);
        $availableRefs = array_map(fn($entry) => $entry['result_ref'], array_slice($history, -$maxEntries));

        return [
            'conversation_id' => $conversationId,
            'total_queries' => $conversation->query_count,
            'recent_queries' => array_slice($history, -$maxEntries),
            'available_references' => $availableRefs,
            'summaries' => [] // For backward compatibility
        ];
    }

    /**
     * Format messages for AI consumption
     */
    private function formatMessagesForAI($messages): array
    {
        $result = [];
        foreach ($messages as $message) {
            $result[] = [
                'role' => $message->role,
                'content' => $message->getEffectiveContent()
            ];
        }
        return $result;
    }

    /**
     * Get aggressively summarized messages when token budget is very tight
     */
    private function getAggressivelySummarizedMessages($messages, int $tokenLimit, string $model): array
    {
        // Use summaries if available, else summarize everything
        $summary = $this->summarizer->summarizeMessages(
            $this->formatMessagesForAI($messages),
            'gpt-3.5-turbo'
        );

        return [
            [
                'role' => 'system',
                'content' => "Conversation summary:\n{$summary}"
            ]
        ];
    }

    /**
     * Update conversation history
     * 
     * @param string $conversationId Conversation identifier
     * @param string $resultRef Result reference ID
     * @param array<string, mixed> $params Query parameters
     * @param array<string, mixed> $result Query result
     * @return void
     */
    private function updateConversationHistory(string $conversationId, string $resultRef, array $params, array $result): void
    {
        $history = Cache::get("conv_history_{$conversationId}", []);
        
        $history[] = [
            'result_ref' => $resultRef,
            'params' => $params,
            'summary' => $this->generateResultSummary($result, $params),
            'timestamp' => now()->toISOString()
        ];

        // Keep only recent entries - use config value or fallback to constant
        $maxEntries = $this->config['max_conversation_length'] ?? self::MAX_CONVERSATION_ENTRIES;
        if (count($history) > $maxEntries) {
            $history = array_slice($history, -$maxEntries);
        }

        // Use conversation TTL (0 = infinite, stored without expiry)
        $ttl = $this->config['conversation_ttl'] ?? 172800;
        if ($ttl > 0) {
            Cache::put("conv_history_{$conversationId}", $history, $ttl);
        } else {
            // Infinite TTL - store without expiration
            Cache::forever("conv_history_{$conversationId}", $history);
        }
    }

    /**
     * Classify query type for context
     * 
     * @param array<string, mixed> $params Query parameters
     * @return string Query type classification
     */
    private function classifyQueryType(array $params): string
    {
        if (isset($params['select']) && count($params['select']) === 1) {
            return 'specific_field';
        }
        
        if (isset($params['where']) && count($params['where']) > 2) {
            return 'complex_filter';
        }
        
        if (isset($params['order'])) {
            return 'sorted_list';
        }
        
        if (($params['limit'] ?? 100) <= 10) {
            return 'sample';
        }
        
        return 'general_query';
    }



    /**
     * Get models used in conversation
     * 
     * @param array<int, mixed> $history Conversation history
     * @return array<string> Used model names
     */
    private function getUsedModels(array $history): array
    {
        $models = [];
        foreach ($history as $entry) {
            $models[] = $entry['params']['model'];
        }
        
        return array_unique($models);
    }

    /**
     * Assess privacy level of result
     * 
     * @param array<string, mixed> $result Query result
     * @return string Privacy level (low, medium, high)
     */
    private function assessPrivacyLevel(array $result): string
    {
        $annotations = $result['annotations'] ?? [];
        
        foreach ($annotations as $annotation) {
            if ($annotation['type'] === 'pii_masking') {
                return 'high';
            }
        }
        
        return 'low';
    }

    /**
     * Clear conversation state
     * 
     * @param string $conversationId Conversation identifier
     * @return void
     */
    public function clearConversation(string $conversationId): void
    {
        $history = Cache::get("conv_history_{$conversationId}", []);
        
        // Clear all result references
        foreach ($history as $entry) {
            Cache::forget("result_{$entry['result_ref']}");
        }
        
        Cache::forget("conv_history_{$conversationId}");
        
        // Delete conversation from database
        if (class_exists(Conversation::class)) {
            Conversation::where('conversation_id', $conversationId)->delete();
        }
    }

    /**
     * Get TTL for query result based on data sensitivity
     * 
     * @param array<string, mixed> $result Query result
     * @return int TTL in seconds
     */
    private function getResultTTL(array $result): int
    {
        // Check if result contains PII data
        $hasPII = false;
        if (isset($result['annotations'])) {
            foreach ($result['annotations'] as $annotation) {
                if ($annotation['type'] === 'pii_masking') {
                    $hasPII = true;
                    break;
                }
            }
        }

        if ($hasPII && isset($this->config['cleanup']['pii_result_max_age'])) {
            // Shorter TTL for PII-containing results
            return $this->config['cleanup']['pii_result_max_age'] * 3600; // Convert hours to seconds
        }

        return $this->config['query_results_ttl'] ?? 3600;
    }

    /**
     * Clean up expired conversation state and query results
     * 
     * @param bool $force Force cleanup regardless of schedule
     * @return array<string, mixed> Cleanup statistics
     */
    public function cleanupExpiredData(bool $force = false): array
    {
        $stats = [
            'conversations_cleaned' => 0,
            'results_cleaned' => 0,
            'total_freed_mb' => 0,
            'cleanup_time' => microtime(true)
        ];

        // Get all conversation keys
        $conversationKeys = $this->getConversationKeys();
        $now = now();

        foreach ($conversationKeys as $key) {
            $conversationId = str_replace('conv_history_', '', $key);
            $history = Cache::get($key, []);

            if (empty($history)) {
                Cache::forget($key);
                $stats['conversations_cleaned']++;
                continue;
            }

            // Check conversation age - skip if TTL is 0 (infinite)
            $conversationTTL = $this->config['conversation_ttl'] ?? 172800;
            
            if ($conversationTTL > 0) {
                $lastEntry = end($history);
                $lastActivity = Carbon::parse($lastEntry['timestamp'] ?? $now);
                $conversationAge = $now->diffInSeconds($lastActivity);

                    if ($conversationAge > $conversationTTL) {
                        // Conversation is too old, clean it up
                        $this->cleanupConversation($conversationId, $history);
                        $stats['conversations_cleaned']++;
                        $stats['results_cleaned'] += count($history);
                    } else {
                        // Clean up only expired results within the conversation
                        $cleanedResults = $this->cleanupExpiredResults($history);
                        $stats['results_cleaned'] += $cleanedResults;
                    }
                } else {
                    // Infinite TTL - only clean up expired query results, keep conversation
                    $cleanedResults = $this->cleanupExpiredResults($history);
                    $stats['results_cleaned'] += $cleanedResults;
            }
        }

        // Clean up expired conversations from database
        $dbCleanupStats = $this->cleanupExpiredDatabaseConversations();
        $stats['conversations_cleaned'] += $dbCleanupStats['conversations_cleaned'];

        $stats['cleanup_time'] = round((microtime(true) - $stats['cleanup_time']) * 1000, 2);
        
        return $stats;
    }

    /**
     * Get all conversation cache keys
     * 
     * @return array<string> Conversation cache keys
     */
    private function getConversationKeys(): array
    {
        // This is a simplified implementation
        // In production, you might use Redis SCAN or maintain a registry
        return []; // Would need cache driver-specific implementation
    }

    /**
     * Clean up a specific conversation and all its results
     * 
     * @param string $conversationId Conversation ID
     * @param array<int, mixed> $history Conversation history
     * @return void
     */
    private function cleanupConversation(string $conversationId, array $history): void
    {
        // Clean up all result references
        foreach ($history as $entry) {
            Cache::forget($entry['result_ref']);
        }

        // Clean up conversation history
        Cache::forget("conv_history_{$conversationId}");
    }

    /**
     * Clean up expired results within a conversation
     * 
     * @param array<int, mixed> $history Conversation history
     * @return int Number of results cleaned
     */
    private function cleanupExpiredResults(array $history): int
    {
        $cleaned = 0;
        $now = now();
        $maxAge = $this->config['query_results_ttl'] ?? 3600;

        foreach ($history as $entry) {
            $entryAge = $now->diffInSeconds(Carbon::parse($entry['timestamp']));
            
            if ($entryAge > $maxAge) {
                Cache::forget($entry['result_ref']);
                $cleaned++;
            }
        }

        return $cleaned;
    }

    /**
     * Get memory usage statistics
     * 
     * @return array<string, mixed> Memory usage stats
     */
    public function getMemoryStats(): array
    {
        // This would need implementation based on your cache driver
        return [
            'total_conversations' => 0, // Count of active conversations
            'total_results' => 0,       // Count of cached results
            'estimated_memory_mb' => 0,  // Estimated memory usage
            'oldest_entry' => null,     // Oldest cache entry
            'cleanup_needed' => false   // Whether cleanup is recommended
        ];
    }

    /**
     * Clean up expired database conversations
     * 
     * Deletes conversations older than the configured TTL.
     * NOTE: Vector store/schema files are NOT deleted here - they are global
     * and only replaced when a new schema is uploaded via export-schema command.
     * 
     * @return array{conversations_cleaned: int} Cleanup statistics
     */
    private function cleanupExpiredDatabaseConversations(): array
    {
        $stats = [
            'conversations_cleaned' => 0,
        ];

        $conversationTTL = $this->config['conversation_ttl'] ?? 172800;
        
        // Skip if TTL is 0 (infinite retention)
        if ($conversationTTL <= 0) {
            return $stats;
        }

        $expirationDate = now()->subSeconds($conversationTTL);

        // Find and delete expired conversations
        $stats['conversations_cleaned'] = Conversation::where('last_activity_at', '<', $expirationDate)->delete();

        return $stats;
    }
}
