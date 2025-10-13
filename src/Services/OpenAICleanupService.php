<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * OpenAI Cleanup Service
 * 
 * Handles deletion of files and vector stores from OpenAI File Storage API
 * to prevent accumulation of unused resources and manage costs.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Services
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @api
 * @group Cleanup Services
 */
class OpenAICleanupService
{
    /**
     * OpenAI API base URL
     */
    private const API_BASE_URL = 'https://api.openai.com/v1';

    /**
     * OpenAI API key
     */
    private string $apiKey;

    /**
     * Initialize the cleanup service
     */
    public function __construct()
    {
        // Try multiple config locations for API key
        $this->apiKey = config('services.openai.api_key') 
            ?? config('ai_responses.api_key')
            ?? config('openai.api_key')
            ?? env('OPENAI_API_KEY', '');
    }

    /**
     * Delete a file from OpenAI storage
     * 
     * @param string $fileId OpenAI file ID (e.g., 'file_abc123')
     * @return bool True if deleted successfully
     * @throws \Exception If deletion fails
     */
    public function deleteFile(string $fileId): bool
    {
        if (empty($this->apiKey)) {
            Log::warning('OpenAI API key not configured - skipping file deletion', ['file_id' => $fileId]);
            return false;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->apiKey,
            ])->delete(self::API_BASE_URL . "/files/{$fileId}");

            if ($response->successful()) {
                Log::info('OpenAI file deleted successfully', ['file_id' => $fileId]);
                return true;
            }

            // File not found is also considered success (already deleted)
            if ($response->status() === 404) {
                Log::info('OpenAI file already deleted', ['file_id' => $fileId]);
                return true;
            }

            Log::error('Failed to delete OpenAI file', [
                'file_id' => $fileId,
                'status' => $response->status(),
                'response' => $response->json()
            ]);

            return false;

        } catch (\Exception $e) {
            Log::error('Exception while deleting OpenAI file', [
                'file_id' => $fileId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Delete a vector store from OpenAI
     * 
     * Note: This also deletes all files associated with the vector store
     * 
     * @param string $vectorStoreId OpenAI vector store ID (e.g., 'vs_abc123')
     * @return bool True if deleted successfully
     * @throws \Exception If deletion fails
     */
    public function deleteVectorStore(string $vectorStoreId): bool
    {
        if (empty($this->apiKey)) {
            Log::warning('OpenAI API key not configured - skipping vector store deletion', [
                'vector_store_id' => $vectorStoreId
            ]);
            return false;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->apiKey,
                'OpenAI-Beta' => 'assistants=v2' // Required for vector stores API
            ])->delete(self::API_BASE_URL . "/vector_stores/{$vectorStoreId}");

            if ($response->successful()) {
                Log::info('OpenAI vector store deleted successfully', [
                    'vector_store_id' => $vectorStoreId
                ]);
                return true;
            }

            // Vector store not found is also considered success
            if ($response->status() === 404) {
                Log::info('OpenAI vector store already deleted', [
                    'vector_store_id' => $vectorStoreId
                ]);
                return true;
            }

            Log::error('Failed to delete OpenAI vector store', [
                'vector_store_id' => $vectorStoreId,
                'status' => $response->status(),
                'response' => $response->json()
            ]);

            return false;

        } catch (\Exception $e) {
            Log::error('Exception while deleting OpenAI vector store', [
                'vector_store_id' => $vectorStoreId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Delete conversation's vector store and schema file
     * 
     * Convenience method to clean up all OpenAI resources for a conversation
     * 
     * @param string|null $vectorStoreId Vector store ID
     * @param string|null $schemaFileId Schema file ID
     * @return array{vector_store_deleted: bool, schema_file_deleted: bool} Deletion results
     */
    public function deleteConversationResources(?string $vectorStoreId, ?string $schemaFileId): array
    {
        $results = [
            'vector_store_deleted' => false,
            'schema_file_deleted' => false,
        ];

        // Delete vector store (this also removes associated files)
        if (!empty($vectorStoreId)) {
            try {
                $results['vector_store_deleted'] = $this->deleteVectorStore($vectorStoreId);
            } catch (\Exception $e) {
                Log::error('Failed to delete vector store during cleanup', [
                    'vector_store_id' => $vectorStoreId,
                    'error' => $e->getMessage()
                ]);
            }
        }

        // Delete standalone schema file (if not part of vector store)
        if (!empty($schemaFileId)) {
            try {
                $results['schema_file_deleted'] = $this->deleteFile($schemaFileId);
            } catch (\Exception $e) {
                Log::error('Failed to delete schema file during cleanup', [
                    'schema_file_id' => $schemaFileId,
                    'error' => $e->getMessage()
                ]);
            }
        }

        return $results;
    }

    /**
     * Check if the service is configured with valid API key
     * 
     * @return bool True if API key is available
     */
    public function isConfigured(): bool
    {
        return !empty($this->apiKey);
    }
}
