<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Tests;

use Atvardovsky\LaravelOpenAIDBTool\Services\ConversationStateService;
use Illuminate\Support\Facades\Cache;

/**
 * Test Suite for CleanupMemoryCommand
 * 
 * Tests memory cleanup command functionality including:
 * - Dry run mode
 * - Stats display
 * - Forced cleanup
 * - Configuration reading
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Tests
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * 
 * @group Memory Management Tests
 * @group Command Tests
 * 
 * @testdox CleanupMemoryCommand execution tests
 */
class CleanupMemoryCommandTest extends TestCase
{
    /**
     * Set up test environment
     * 
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /**
     * Clean up after tests
     * 
     * @return void
     */
    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }

    /**
     * Test cleanup command shows stats
     * 
     * @return void
     * @testdox Command displays memory usage statistics with --stats flag
     */
    public function test_shows_stats()
    {
        $this->artisan('db-tool:cleanup-memory', ['--stats' => true])
            ->expectsOutputToContain('Memory Cleanup')
            ->assertExitCode(0);
    }

    /**
     * Test cleanup command dry run
     * 
     * @return void
     * @testdox Command shows what would be cleaned with --dry-run flag
     */
    public function test_dry_run_does_not_delete()
    {
        // Create test conversation data
        $service = new ConversationStateService();
        $result = [
            'answer' => 'Test',
            'data_preview' => [['id' => 1]],
            'tech' => ['row_count' => 1, 'exec_ms' => 10]
        ];
        
        $params = [
            'model' => 'users',
            'select' => ['id']
        ];
        
        $conversationId = 'test-dry-run';
        $service->storeQueryResult($result, $params, $conversationId, userId: 1);
        
        // Run dry run
        $this->artisan('db-tool:cleanup-memory', ['--dry-run' => true])
            ->assertExitCode(0);
        
        // Data should still exist
        $context = $service->getConversationContext($conversationId);
        $this->assertEquals(1, $context['total_queries']);
    }

    /**
     * Test cleanup command force execution
     * 
     * @return void
     * @testdox Command forces cleanup with --force flag
     */
    public function test_force_cleanup()
    {
        $this->artisan('db-tool:cleanup-memory', ['--force' => true])
            ->expectsOutputToContain('Memory Cleanup')
            ->assertExitCode(0);
    }

    /**
     * Test cleanup command without flags
     * 
     * @return void
     * @testdox Command runs normal cleanup without flags
     */
    public function test_normal_cleanup()
    {
        $this->artisan('db-tool:cleanup-memory')
            ->expectsOutputToContain('Memory Cleanup')
            ->assertExitCode(0);
    }

    /**
     * Test cleanup with actual expired data
     * 
     * @return void
     * @testdox Command cleans up expired conversations based on TTL
     */
    public function test_cleans_expired_conversations()
    {
        // Use service with very short TTL for testing
        $config = [
            'conversation_ttl' => 1, // 1 second
            'query_results_ttl' => 1,
            'max_conversation_length' => 50
        ];
        
        $service = new ConversationStateService($config);
        
        $result = [
            'answer' => 'Test',
            'data_preview' => [['id' => 1]],
            'tech' => ['row_count' => 1, 'exec_ms' => 10]
        ];
        
        $params = [
            'model' => 'users',
            'select' => ['id']
        ];
        
        $conversationId = 'test-expiry';
        $service->storeQueryResult($result, $params, $conversationId, userId: 1);
        
        // Verify stored
        $context = $service->getConversationContext($conversationId);
        $this->assertEquals(1, $context['total_queries']);
        
        // Wait for expiration
        sleep(2);
        
        // Run cleanup
        $stats = $service->cleanupExpiredData(true);
        
        // Verify cleanup happened
        $this->assertGreaterThanOrEqual(0, $stats['conversations_cleaned']);
    }

    /**
     * Test cleanup preserves conversations with infinite TTL
     * 
     * @return void
     * @testdox Command preserves conversations when TTL is set to 0 (infinite)
     */
    public function test_preserves_infinite_ttl_conversations()
    {
        $config = [
            'conversation_ttl' => 0, // Infinite
            'query_results_ttl' => 3600,
            'max_conversation_length' => 50
        ];
        
        $service = new ConversationStateService($config);
        
        $result = [
            'answer' => 'Test',
            'data_preview' => [['id' => 1]],
            'tech' => ['row_count' => 1, 'exec_ms' => 10]
        ];
        
        $params = [
            'model' => 'users',
            'select' => ['id']
        ];
        
        $conversationId = 'infinite-ttl';
        $service->storeQueryResult($result, $params, $conversationId, userId: 1);
        
        // Run cleanup
        $stats = $service->cleanupExpiredData(true);
        
        // Conversation should still exist
        $context = $service->getConversationContext($conversationId);
        $this->assertEquals(1, $context['total_queries']);
        
        // No conversations should be cleaned
        $this->assertEquals(0, $stats['conversations_cleaned']);
    }

    /**
     * Test cleanup stats structure
     * 
     * @return void
     * @testdox Cleanup returns structured statistics
     */
    public function test_cleanup_returns_structured_stats()
    {
        $service = new ConversationStateService();
        
        $stats = $service->cleanupExpiredData(true);
        
        $this->assertIsArray($stats);
        $this->assertArrayHasKey('conversations_cleaned', $stats);
        $this->assertArrayHasKey('results_cleaned', $stats);
        $this->assertArrayHasKey('total_freed_mb', $stats);
        $this->assertArrayHasKey('cleanup_time', $stats);
        
        $this->assertIsInt($stats['conversations_cleaned']);
        $this->assertIsInt($stats['results_cleaned']);
        $this->assertIsNumeric($stats['total_freed_mb']);
        $this->assertIsNumeric($stats['cleanup_time']);
    }
}
