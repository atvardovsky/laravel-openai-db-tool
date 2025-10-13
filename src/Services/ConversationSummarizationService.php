<?php

declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Services;

use Atvardovsky\LaravelOpenAIResponses\Services\AIResponsesService;
use Illuminate\Support\Facades\Log;

/**
 * Conversation Summarization Service
 * 
 * Provides intelligent conversation summarization using OpenAI to reduce
 * token usage while maintaining context. Implements hybrid approach:
 * structured summaries + AI-generated narrative summaries.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Services
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.1.0
 * 
 * @api
 * @group Conversation Management
 */
class ConversationSummarizationService
{
    private AIResponsesService $aiService;
    private TokenCountingService $tokenCounter;

    public function __construct(
        AIResponsesService $aiService,
        TokenCountingService $tokenCounter
    ) {
        $this->aiService = $aiService;
        $this->tokenCounter = $tokenCounter;
    }

    /**
     * Summarize a batch of messages using AI
     * 
     * @param array<int, array<string, mixed>> $messages Messages to summarize
     * @param string $model Model to use for summarization (cheaper model recommended)
     * @return string Summarized content
     */
    public function summarizeMessages(array $messages, string $model = 'gpt-3.5-turbo'): string
    {
        if (empty($messages)) {
            return '';
        }

        // Build conversation text from messages
        $conversationText = $this->buildConversationText($messages);

        // Get summarization prompt from config
        $systemPrompt = config(
            'db_tool.prompts.summarization',
            'You are a conversation summarizer. Create a concise summary that preserves key facts, decisions, and context.'
        );
        
        // Create summarization prompt
        $summaryPrompt = [
            [
                'role' => 'system',
                'content' => $systemPrompt
            ],
            [
                'role' => 'user',
                'content' => "Summarize this conversation, preserving all important context:\n\n{$conversationText}"
            ]
        ];

        try {
            $response = $this->aiService->respond($summaryPrompt, [
                'temperature' => 0.3,
                'max_tokens' => 500,
                'model' => $model
            ]);

            $summary = $response['choices'][0]['message']['content'] ?? '';
            
            if (empty($summary)) {
                Log::warning('AI summarization returned empty result', [
                    'message_count' => count($messages)
                ]);
                return $this->createFallbackSummary($messages);
            }

            return $summary;

        } catch (\Exception $e) {
            Log::error('AI summarization failed, using fallback', [
                'error' => $e->getMessage(),
                'message_count' => count($messages)
            ]);
            
            return $this->createFallbackSummary($messages);
        }
    }

    /**
     * Create structured summary without AI (fallback)
     * 
     * @param array<int, array<string, mixed>> $messages Messages to summarize
     * @return string Structured summary
     */
    public function createFallbackSummary(array $messages): string
    {
        $queryCount = 0;
        $models = [];
        $keyInsights = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'user') {
                $queryCount++;
            } elseif ($message['role'] === 'assistant') {
                // Extract model mentions from content
                if (preg_match_all('/\b(users?|orders?|products?|payments?)\b/i', $message['content'], $matches)) {
                    $models = array_merge($models, $matches[1]);
                }
                
                // Extract insights (simplified)
                if (strlen($message['content']) > 100) {
                    $keyInsights[] = substr($message['content'], 0, 100) . '...';
                }
            }
        }

        $models = array_unique(array_map('strtolower', $models));
        
        $summary = "Conversation summary:\n";
        $summary .= "- Total queries: {$queryCount}\n";
        
        if (!empty($models)) {
            $summary .= "- Models queried: " . implode(', ', $models) . "\n";
        }
        
        if (!empty($keyInsights)) {
            $summary .= "- Key insights: " . implode('; ', array_slice($keyInsights, 0, 3));
        }

        return $summary;
    }

    /**
     * Build conversation text from messages
     * 
     * @param array<int, array<string, mixed>> $messages Messages array
     * @return string Formatted conversation text
     */
    private function buildConversationText(array $messages): string
    {
        $text = '';
        
        foreach ($messages as $message) {
            $role = ucfirst($message['role']);
            $content = $message['content'] ?? '';
            
            // Skip system messages in summarization
            if ($message['role'] === 'system') {
                continue;
            }
            
            $text .= "{$role}: {$content}\n\n";
        }

        return trim($text);
    }

    /**
     * Summarize a single message content
     * 
     * @param string $content Message content
     * @param int $maxLength Maximum summary length in characters
     * @return string Summarized content
     */
    public function summarizeContent(string $content, int $maxLength = 200): string
    {
        if (strlen($content) <= $maxLength) {
            return $content;
        }

        // Simple truncation with ellipsis
        return substr($content, 0, $maxLength - 3) . '...';
    }

    /**
     * Determine if messages should be summarized based on token count
     * 
     * @param array<int, array<string, mixed>> $messages Messages array
     * @param int $threshold Token threshold
     * @param string $model Model name
     * @return bool True if summarization recommended
     */
    public function shouldSummarize(array $messages, int $threshold = 2000, string $model = 'gpt-4'): bool
    {
        return $this->tokenCounter->countMessagesTokens($messages, $model) > $threshold;
    }

    /**
     * Create sliding window summary
     * Keep recent messages intact, summarize older ones
     * 
     * @param array<int, array<string, mixed>> $messages All messages
     * @param int $keepRecentCount Number of recent messages to keep intact
     * @param string $model Model for summarization
     * @return array<string, mixed> Array with 'summary' and 'recent_messages'
     */
    public function createSlidingWindowSummary(
        array $messages,
        int $keepRecentCount = 10,
        string $model = 'gpt-3.5-turbo'
    ): array {
        if (count($messages) <= $keepRecentCount) {
            return [
                'summary' => null,
                'recent_messages' => $messages
            ];
        }

        // Split messages
        $oldMessages = array_slice($messages, 0, -$keepRecentCount);
        $recentMessages = array_slice($messages, -$keepRecentCount);

        // Summarize old messages
        $summary = $this->summarizeMessages($oldMessages, $model);

        return [
            'summary' => $summary,
            'recent_messages' => $recentMessages
        ];
    }

    /**
     * Calculate token savings from summarization
     * 
     * @param array<int, array<string, mixed>> $originalMessages Original messages
     * @param string $summary Summary text
     * @param string $model Model name
     * @return int Token savings
     */
    public function calculateTokenSavings(
        array $originalMessages,
        string $summary,
        string $model = 'gpt-4'
    ): int {
        $originalTokens = $this->tokenCounter->countMessagesTokens($originalMessages, $model);
        $summaryTokens = $this->tokenCounter->countTokens($summary, $model);
        
        return max(0, $originalTokens - $summaryTokens);
    }
}
