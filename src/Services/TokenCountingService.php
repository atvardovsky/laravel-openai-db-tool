<?php

declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Services;

use Yethee\Tiktoken\EncoderProvider;

/**
 * Token Counting Service
 * 
 * Provides accurate token counting for OpenAI models using tiktoken.
 * Supports multiple encoding formats (cl100k_base for GPT-4, p50k_base for GPT-3.5).
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Services
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.1.0
 * 
 * @api
 * @group Token Management
 */
class TokenCountingService
{
    private EncoderProvider $provider;
    
    /**
     * Model to encoding mapping
     */
    private const MODEL_ENCODINGS = [
        'gpt-4' => 'cl100k_base',
        'gpt-4-turbo' => 'cl100k_base',
        'gpt-4o' => 'o200k_base',
        'gpt-4o-mini' => 'o200k_base',
        'gpt-3.5-turbo' => 'cl100k_base',
    ];

    public function __construct()
    {
        $this->provider = new EncoderProvider();
    }

    /**
     * Count tokens in a text string
     * 
     * @param string $text Text to count tokens for
     * @param string $model Model name (default: gpt-4)
     * @return int Token count
     */
    public function countTokens(string $text, string $model = 'gpt-4'): int
    {
        if (empty($text)) {
            return 0;
        }

        $encoding = $this->getEncodingForModel($model);
        $encoder = $this->provider->get($encoding);
        
        return count($encoder->encode($text));
    }

    /**
     * Count tokens in a messages array
     * 
     * @param array<int, array<string, mixed>> $messages OpenAI messages format
     * @param string $model Model name
     * @return int Total token count
     */
    public function countMessagesTokens(array $messages, string $model = 'gpt-4'): int
    {
        $totalTokens = 0;
        $tokensPerMessage = 3; // Every message follows <im_start>{role/name}\n{content}<im_end>\n
        $tokensPerName = 1; // if there's a name, the role is omitted

        foreach ($messages as $message) {
            $totalTokens += $tokensPerMessage;
            
            foreach ($message as $key => $value) {
                if ($key === 'name') {
                    $totalTokens += $tokensPerName;
                }
                
                if (is_string($value)) {
                    $totalTokens += $this->countTokens($value, $model);
                } elseif (is_array($value)) {
                    // Handle tool_calls or other array content
                    $totalTokens += $this->countTokens(json_encode($value), $model);
                }
            }
        }
        
        $totalTokens += 3; // Every reply is primed with <im_start>assistant
        
        return $totalTokens;
    }

    /**
     * Estimate token count (faster, less accurate alternative)
     * 
     * @param string $text Text to estimate
     * @return int Estimated token count
     */
    public function estimateTokens(string $text): int
    {
        // Rough estimation: 1 token ≈ 4 characters for English text
        return (int) ceil(strlen($text) / 4);
    }

    /**
     * Check if messages exceed token limit
     * 
     * @param array<int, array<string, mixed>> $messages Messages array
     * @param int $limit Token limit
     * @param string $model Model name
     * @return bool True if exceeds limit
     */
    public function exceedsLimit(array $messages, int $limit, string $model = 'gpt-4'): bool
    {
        return $this->countMessagesTokens($messages, $model) > $limit;
    }

    /**
     * Get encoding name for a model
     * 
     * @param string $model Model name
     * @return string Encoding name
     */
    private function getEncodingForModel(string $model): string
    {
        // Handle model variants (e.g., gpt-4-0613 -> gpt-4)
        foreach (self::MODEL_ENCODINGS as $baseModel => $encoding) {
            if (str_starts_with($model, $baseModel)) {
                return $encoding;
            }
        }

        // Default to cl100k_base for unknown models
        return 'cl100k_base';
    }

    /**
     * Get available token budget for new content
     * 
     * @param array<int, array<string, mixed>> $currentMessages Current messages
     * @param int $maxTokens Maximum context window
     * @param int $completionTokens Reserve tokens for completion
     * @param string $model Model name
     * @return int Available tokens
     */
    public function getAvailableTokens(
        array $currentMessages,
        int $maxTokens = 8000,
        int $completionTokens = 1000,
        string $model = 'gpt-4'
    ): int {
        $usedTokens = $this->countMessagesTokens($currentMessages, $model);
        $available = $maxTokens - $usedTokens - $completionTokens;
        
        return max(0, $available);
    }

    /**
     * Split text into chunks within token limit
     * 
     * @param string $text Text to split
     * @param int $maxTokensPerChunk Maximum tokens per chunk
     * @param string $model Model name
     * @return array<string> Text chunks
     */
    public function splitIntoChunks(string $text, int $maxTokensPerChunk = 1000, string $model = 'gpt-4'): array
    {
        $encoding = $this->getEncodingForModel($model);
        $encoder = $this->provider->get($encoding);
        
        $tokens = $encoder->encode($text);
        $chunks = [];
        
        foreach (array_chunk($tokens, $maxTokensPerChunk) as $tokenChunk) {
            $chunks[] = $encoder->decode($tokenChunk);
        }
        
        return $chunks;
    }
}
