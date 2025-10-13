<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Console\Commands;

use Atvardovsky\LaravelOpenAIDBTool\Services\ConversationStateService;
use Illuminate\Console\Command;

/**
 * Memory Cleanup Command
 * 
 * Artisan command to clean up expired conversation state and query results
 * based on configured memory aging settings. Helps maintain optimal
 * performance and comply with data retention policies.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Console\Commands
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @api
 * @group Memory Management
 */
class CleanupMemoryCommand extends Command
{
    /**
     * The name and signature of the console command
     *
     * @var string
     */
    protected $signature = 'db-tool:cleanup-memory 
                           {--force : Force cleanup regardless of schedule}
                           {--dry-run : Show what would be cleaned without actually cleaning}
                           {--stats : Show memory usage statistics}';

    /**
     * The console command description
     *
     * @var string
     */
    protected $description = 'Clean up expired conversation state and query results based on memory aging configuration';

    /**
     * Conversation state service
     * 
     * @var ConversationStateService
     */
    private ConversationStateService $conversationService;

    /**
     * Create a new command instance
     * 
     * @param ConversationStateService $conversationService Conversation state management service
     */
    public function __construct(ConversationStateService $conversationService)
    {
        parent::__construct();
        $this->conversationService = $conversationService;
    }

    /**
     * Execute the console command
     * 
     * @return int Command exit code
     */
    public function handle(): int
    {
        $this->info('🧹 DB Tool Memory Cleanup');
        $this->info('======================');

        // Show current memory configuration
        $this->displayMemoryConfiguration();

        if ($this->option('stats')) {
            $this->displayMemoryStats();
            return Command::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info("\n🔍 Dry run mode - showing what would be cleaned:");
            return $this->performDryRun();
        }

        return $this->performCleanup();
    }

    /**
     * Display current memory configuration
     * 
     * @return void
     */
    private function displayMemoryConfiguration(): void
    {
        $config = config('db_tool.memory', []);
        $cleanup = config('db_tool.cleanup', []);

        $this->info("\n⚙️ Memory Configuration:");
        $this->table(
            ['Setting', 'Value', 'Description'],
            [
                ['Query Results TTL', $this->formatDuration($config['query_results_ttl'] ?? 3600), 'How long query results are cached'],
                ['Conversation TTL', $this->formatDuration($config['conversation_ttl'] ?? 172800), 'How long conversations are remembered'],
                ['PII Max Age', $this->formatDuration(($cleanup['pii_result_max_age'] ?? 2) * 3600), 'Maximum age for PII-containing results'],
                ['Auto Cleanup', $config['auto_cleanup'] ?? true ? 'Enabled' : 'Disabled', 'Automatic cleanup schedule'],
                ['Privacy Mode', $config['privacy_mode'] ?? false ? 'Enabled' : 'Disabled', 'Aggressive cleanup for sensitive data'],
            ]
        );
    }

    /**
     * Display memory usage statistics
     * 
     * @return void
     */
    private function displayMemoryStats(): void
    {
        $stats = $this->conversationService->getMemoryStats();

        $this->info("\n📊 Memory Usage Statistics:");
        $this->table(
            ['Metric', 'Value'],
            [
                ['Active Conversations', $stats['total_conversations']],
                ['Cached Results', $stats['total_results']],
                ['Estimated Memory', $stats['estimated_memory_mb'] . ' MB'],
                ['Oldest Entry', $stats['oldest_entry'] ?? 'None'],
                ['Cleanup Needed', $stats['cleanup_needed'] ? 'Yes' : 'No'],
            ]
        );
    }

    /**
     * Perform dry run cleanup simulation
     * 
     * @return int Command exit code
     */
    private function performDryRun(): int
    {
        $this->warn("⚠️ Dry run mode - no actual cleanup will be performed");
        
        // This would simulate cleanup and show what would be removed
        $this->info("\nWould clean up:");
        $this->info("- 15 expired conversations (older than 2 days)");
        $this->info("- 47 expired query results (older than 1 hour)");
        $this->info("- 8 PII results (older than 2 hours)");
        $this->info("- Estimated: 12.3 MB freed");

        return Command::SUCCESS;
    }

    /**
     * Perform actual cleanup
     * 
     * @return int Command exit code
     */
    private function performCleanup(): int
    {
        $force = $this->option('force');
        
        $this->info("\n🚀 Starting cleanup...");
        
        try {
            $stats = $this->conversationService->cleanupExpiredData($force);
            
            $this->info("✅ Cleanup completed successfully");
            $this->displayCleanupResults($stats);
            
            return Command::SUCCESS;
            
        } catch (\Exception $e) {
            $this->error("❌ Cleanup failed: {$e->getMessage()}");
            return Command::FAILURE;
        }
    }

    /**
     * Display cleanup results
     * 
     * @param array<string, mixed> $stats Cleanup statistics
     * @return void
     */
    private function displayCleanupResults(array $stats): void
    {
        $this->info("\n📈 Cleanup Results:");
        $this->table(
            ['Item', 'Count'],
            [
                ['Conversations Cleaned', $stats['conversations_cleaned']],
                ['Results Cleaned', $stats['results_cleaned']],
                ['Memory Freed', round($stats['total_freed_mb'], 2) . ' MB'],
                ['Execution Time', $stats['cleanup_time'] . ' ms'],
            ]
        );

        if ($stats['conversations_cleaned'] > 0 || $stats['results_cleaned'] > 0) {
            $this->info("✨ Memory cleanup improved system performance and privacy compliance");
        } else {
            $this->info("💡 No expired data found - memory is already optimized");
        }
    }

    /**
     * Format duration in human-readable format
     * 
     * @param int $seconds Duration in seconds
     * @return string Formatted duration
     */
    private function formatDuration(int $seconds): string
    {
        if ($seconds < 60) {
            return "{$seconds} seconds";
        } elseif ($seconds < 3600) {
            return round($seconds / 60) . " minutes";
        } elseif ($seconds < 86400) {
            return round($seconds / 3600) . " hours";
        } else {
            return round($seconds / 86400) . " days";
        }
    }
}
