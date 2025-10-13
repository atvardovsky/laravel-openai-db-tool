<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Console\Commands;

use Atvardovsky\LaravelOpenAIDBTool\Models\Setting;
use Atvardovsky\LaravelOpenAIDBTool\Services\DatabaseSchemaService;
use Atvardovsky\LaravelOpenAIDBTool\Services\OpenAICleanupService;
use Atvardovsky\LaravelOpenAIResponses\Services\VectorStoreService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Export Database Schema Command
 * 
 * Artisan command to export database schema documentation for AI consumption.
 * Generates comprehensive schema files that can be uploaded to OpenAI file storage
 * to provide context for better query generation.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Console\Commands
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @api
 * @group Schema Management
 */
class ExportSchemaCommand extends Command
{
    /**
     * The name and signature of the console command
     *
     * @var string
     */
    protected $signature = 'db-tool:export-schema 
                           {--format=json : Export format (json, markdown, yaml)}
                           {--output= : Output file path (optional)}
                           {--upload : Create OpenAI vector store with schema}';

    /**
     * The console command description
     *
     * @var string
     */
    protected $description = 'Export database schema documentation for AI query context';

    /**
     * Database schema service
     * 
     * @var DatabaseSchemaService
     */
    private DatabaseSchemaService $schemaService;

    /**
     * Create a new command instance
     * 
     * @param DatabaseSchemaService $schemaService Schema documentation service
     */
    public function __construct(DatabaseSchemaService $schemaService)
    {
        parent::__construct();
        $this->schemaService = $schemaService;
    }

    /**
     * Execute the console command
     * 
     * @return int Command exit code
     */
    public function handle(): int
    {
        $this->info('🔍 Generating database schema documentation...');

        try {
            $format = $this->option('format');
            $outputPath = $this->option('output');
            $upload = $this->option('upload');

            // Generate schema documentation
            $content = $this->schemaService->exportSchema($format);
            
            // Determine output file path
            if (!$outputPath) {
                $timestamp = now()->format('Y-m-d_H-i-s');
                $outputPath = storage_path("app/db-schema-{$timestamp}.{$format}");
            }

            // Write to file
            File::put($outputPath, $content);
            $this->info("✅ Schema exported to: {$outputPath}");

            // Display statistics
            $this->displayStatistics();

            // Upload to OpenAI if requested
            if ($upload) {
                $this->uploadToOpenAI($outputPath, $format);
            }

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $this->error("❌ Failed to export schema: {$e->getMessage()}");
            return Command::FAILURE;
        }
    }

    /**
     * Display schema statistics
     * 
     * @return void
     */
    private function displayStatistics(): void
    {
        $documentation = $this->schemaService->generateSchemaDocumentation();
        
        $this->info("\n📊 Schema Statistics:");
        $this->table(
            ['Metric', 'Value'],
            [
                ['Total Models', count($documentation['models'])],
                ['Total Fields', $this->countTotalFields($documentation['models'])],
                ['PII Fields', $this->countPIIFields($documentation['models'])],
                ['Relationships', $this->countRelationships($documentation['relationships'])],
                ['Query Examples', count($documentation['query_examples']['basic_queries'])]
            ]
        );

        // Display model overview
        $this->info("\n📋 Models Overview:");
        $modelRows = [];
        foreach ($documentation['models'] as $model) {
            $modelRows[] = [
                $model['name'],
                $model['table'],
                count($model['fields']),
                $model['data_sensitivity']['privacy_level'],
                $model['description']
            ];
        }
        
        $this->table(
            ['Model', 'Table', 'Fields', 'Privacy', 'Description'],
            $modelRows
        );
    }

    /**
     * Upload schema to OpenAI and create vector store
     * 
     * Uses the base package's VectorStoreService to properly create
     * a vector store with file search capabilities for AI assistants.
     * 
     * @param string $filePath Path to schema file
     * @param string $format File format
     * @return void
     */
    private function uploadToOpenAI(string $filePath, string $format): void
    {
        $this->info("\n☁️ Creating vector store with database schema...");

        try {
            // Get schema content
            $schemaContent = File::get($filePath);
            
            // Use base package's VectorStoreService
            $vectorStoreService = app(VectorStoreService::class);
            
            // Create vector store with schema file
            $vectorStoreName = 'DB Schema - ' . config('app.name') . ' - ' . now()->format('Y-m-d H:i');
            $result = $vectorStoreService->createFromSchema($schemaContent, $vectorStoreName);
            
            $this->info("✅ Successfully created vector store");
            $this->info("📦 Vector Store ID: {$result['vector_store_id']}");
            $this->info("📁 File ID: {$result['file_id']}");
            $this->info("📊 Status: {$result['status']}");
            $this->newLine();
            $this->info("💡 To use with OpenAI Assistants:");
            $this->info("   1. Add file_search tool to your assistant");
            $this->info("   2. Attach vector store ID: {$result['vector_store_id']}");
            $this->info("   3. AI can now search your database schema!");
            
            // Store new IDs globally in cache (30 days TTL)
            $this->storeGlobalSchemaIds($result['vector_store_id'], $result['file_id']);

        } catch (\Exception $e) {
            $this->error("❌ Vector store creation failed: {$e->getMessage()}");
            $this->newLine();
            $this->warn("💡 Make sure OPENAI_API_KEY is set in your .env file");
        }
    }

    /**
     * Delete old schema files and vector store from OpenAI
     * 
     * @return void
     */
    private function deleteOldSchema(): void
    {
        $oldVectorStoreId = Setting::get('global_vector_store_id');
        $oldSchemaFileId = Setting::get('global_schema_file_id');

        if (!$oldVectorStoreId && !$oldSchemaFileId) {
            return; // No old schema to delete
        }

        $this->warn("🗑️ Deleting old schema from OpenAI...");

        try {
            $cleanupService = app(OpenAICleanupService::class);

            if (!$cleanupService->isConfigured()) {
                $this->warn("⚠️ OpenAI API key not configured - skipping old schema deletion");
                return;
            }

            $results = $cleanupService->deleteConversationResources($oldVectorStoreId, $oldSchemaFileId);

            if ($results['vector_store_deleted']) {
                $this->info("   ✓ Old vector store deleted: {$oldVectorStoreId}");
            }
            if ($results['schema_file_deleted']) {
                $this->info("   ✓ Old schema file deleted: {$oldSchemaFileId}");
            }

        } catch (\Exception $e) {
            $this->warn("⚠️ Failed to delete old schema: {$e->getMessage()}");
            $this->warn("   Continuing with new upload...");
        }
    }

    /**
     * Store global schema IDs in database
     * 
     * @param string $vectorStoreId Vector store ID
     * @param string $fileId Schema file ID
     * @return void
     */
    private function storeGlobalSchemaIds(string $vectorStoreId, string $fileId): void
    {
        // Delete old schema before storing new one
        $this->deleteOldSchema();

        // Store new IDs in database (persistent)
        // Ensure values are strings, not arrays
        $vectorStoreIdStr = is_array($vectorStoreId) ? $vectorStoreId[0] ?? '' : $vectorStoreId;
        $fileIdStr = is_array($fileId) ? $fileId[0] ?? '' : $fileId;
        
        Setting::set('global_vector_store_id', $vectorStoreIdStr, 'string', 'OpenAI vector store ID for database schema');
        Setting::set('global_schema_file_id', $fileIdStr, 'string', 'OpenAI file ID for database schema document');
        Setting::set('schema_uploaded_at', now()->toIso8601String(), 'string', 'Timestamp when schema was last uploaded');

        $this->info("✅ Schema IDs stored globally in database for all conversations");
    }

    /**
     * Count total fields across all models
     * 
     * @param array<string, mixed> $models Model documentation
     * @return int Total field count
     */
    private function countTotalFields(array $models): int
    {
        return array_sum(array_map(fn($model) => count($model['fields']), $models));
    }

    /**
     * Count PII fields across all models
     * 
     * @param array<string, mixed> $models Model documentation
     * @return int PII field count
     */
    private function countPIIFields(array $models): int
    {
        $count = 0;
        foreach ($models as $model) {
            foreach ($model['fields'] as $field) {
                if ($field['is_pii']) {
                    $count++;
                }
            }
        }
        return $count;
    }

    /**
     * Count total relationships
     * 
     * @param array<string, mixed> $relationships Relationship documentation
     * @return int Total relationship count
     */
    private function countRelationships(array $relationships): int
    {
        $count = 0;
        foreach ($relationships as $modelRelations) {
            foreach ($modelRelations as $relationType => $relations) {
                $count += count($relations);
            }
        }
        return $count;
    }
}
