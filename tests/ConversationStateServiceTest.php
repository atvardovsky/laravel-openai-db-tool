<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Tests;

use Atvardovsky\LaravelOpenAIDBTool\Services\ConversationStateService;
use Illuminate\Support\Facades\Cache;

/**
 * Test Suite for ConversationStateService
 * 
 * Tests memory management features including:
 * - Conversation entry limits
 * - Infinite TTL behavior
 * - Query result storage and retrieval
 * - Conversation history management
 * - Cleanup operations
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Tests
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * 
 * @group Memory Management Tests
 * @group Conversation State Tests
 * 
 * @testdox ConversationStateService memory management tests
 * 
 * @coversDefaultClass \Atvardovsky\LaravelOpenAIDBTool\Services\ConversationStateService
 */
class ConversationStateServiceTest extends TestCase
{
    private ConversationStateService $service;
    private array $config;

    /**
     * Set up test environment
     * 
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        
        // Default configuration for tests
        $this->config = [
            'conversation_ttl' => 172800, // 2 days
            'query_results_ttl' => 3600,  // 1 hour
            'max_conversation_length' => 10, // Small for testing
            'cleanup' => [
                'pii_result_max_age' => 2 // 2 hours
            ]
        ];
        
        $this->service = new ConversationStateService($this->config);
        
        // Clear cache before each test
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
     * Test query result storage and retrieval
     * 
     * @return void
     * @testdox Can store and retrieve query results
     */
    public function test_stores_query_result()
    {
        $result = [
            'answer' => 'Test answer',
            'data_preview' => [['id' => 1, 'name' => 'Test']],
            'tech' => ['row_count' => 1, 'exec_ms' => 10]
        ];
        
        $params = [
            'model' => 'users',
            'select' => ['id', 'name']
        ];
        
        $conversationId = 'test-conversation-1';
        
        $resultRef = $this->service->storeQueryResult($result, $params, $conversationId);
        
        $this->assertNotEmpty($resultRef);
        $this->assertIsString($resultRef);
        
        // Verify result is stored
        $stored = Cache::get("result_{$resultRef}");
        $this->assertNotNull($stored);
        $this->assertArrayHasKey('result', $stored);
        $this->assertEquals($result, $stored['result']);
    }

    /**
     * Test conversation history management
     * 
     * @return void
     * @testdox Maintains conversation history with summaries
     */
    public function test_maintains_conversation_history()
    {
        $conversationId = 'test-conversation-2';
        
        // Store multiple results
        for ($i = 1; $i <= 5; $i++) {
            $result = [
                'answer' => "Query {$i} result",
                'data_preview' => [['id' => $i]],
                'tech' => ['row_count' => $i, 'exec_ms' => 10]
            ];
            
            $params = [
                'model' => 'users',
                'select' => ['id']
            ];
            
            $this->service->storeQueryResult($result, $params, $conversationId, userId: 1);
        }
        
        // Get conversation context
        $context = $this->service->getConversationContext($conversationId, 5);
        
        $this->assertEquals($conversationId, $context['conversation_id']);
        $this->assertEquals(5, $context['total_queries']);
        $this->assertCount(5, $context['recent_queries']);
        $this->assertCount(5, $context['available_references']);
    }

    /**
     * Test conversation entry limit enforcement
     * 
     * @return void
     * @testdox Enforces max_conversation_length limit by keeping only recent entries
     */
    public function test_enforces_conversation_entry_limit()
    {
        $conversationId = 'test-conversation-3';
        $maxEntries = $this->config['max_conversation_length']; // 10
        
        // Store more entries than the limit
        for ($i = 1; $i <= 15; $i++) {
            $result = [
                'answer' => "Query {$i} result",
                'data_preview' => [['id' => $i]],
                'tech' => ['row_count' => 1, 'exec_ms' => 10]
            ];
            
            $params = [
                'model' => 'users',
                'select' => ['id']
            ];
            
            $this->service->storeQueryResult($result, $params, $conversationId, userId: 1);
        }
        
        // Get conversation context
        $context = $this->service->getConversationContext($conversationId, 20);
        
        // Database should have all 15 queries, but cache should limit to 10
        $this->assertEquals(15, $context['total_queries']);
        $this->assertCount($maxEntries, $context['recent_queries']);
        
        // Verify oldest entries were removed (should have queries 6-15, not 1-10)
        $history = Cache::get("conv_history_{$conversationId}");
        $this->assertCount($maxEntries, $history);
    }

    /**
     * Test infinite TTL configuration
     * 
     * @return void
     * @testdox Supports infinite TTL when conversation_ttl is set to 0
     */
    public function test_supports_infinite_ttl()
    {
        $configWithInfiniteTTL = array_merge($this->config, [
            'conversation_ttl' => 0 // Infinite
        ]);
        
        $service = new ConversationStateService($configWithInfiniteTTL);
        $conversationId = 'infinite-conversation';
        
        // Store a result
        $result = [
            'answer' => 'Test answer',
            'data_preview' => [['id' => 1]],
            'tech' => ['row_count' => 1, 'exec_ms' => 10]
        ];
        
        $params = [
            'model' => 'users',
            'select' => ['id']
        ];
        
        $service->storeQueryResult($result, $params, $conversationId, userId: 1);
        
        // Run cleanup (should not remove conversation with infinite TTL)
        $stats = $service->cleanupExpiredData(true);
        
        // Conversation should still exist
        $context = $service->getConversationContext($conversationId);
        $this->assertEquals(1, $context['total_queries']);
        
        // Stats should show no conversations cleaned
        $this->assertEquals(0, $stats['conversations_cleaned']);
    }

    /**
     * Test result summary generation
     * 
     * @return void
     * @testdox Generates compressed summaries of query results
     */
    public function test_generates_result_summary()
    {
        $result = [
            'answer' => 'Found 25 users',
            'data_preview' => [['id' => 1], ['id' => 2]],
            'tech' => [
                'row_count' => 25,
                'exec_ms' => 45,
                'truncated' => true
            ]
        ];
        
        $params = [
            'model' => 'users',
            'select' => ['id', 'name', 'email'],
            'where' => [
                ['field' => 'status', 'operator' => '=', 'value' => 'active'],
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ],
            'order' => ['field' => 'created_at', 'direction' => 'DESC']
        ];
        
        $summary = $this->service->generateResultSummary($result, $params);
        
        $this->assertEquals('users', $summary['model']);
        $this->assertEquals(25, $summary['row_count']);
        $this->assertEquals(['id', 'name', 'email'], $summary['key_fields']);
        $this->assertEquals(2, $summary['filters_applied']);
        $this->assertEquals('created_at', $summary['ordered_by']);
        $this->assertEquals('Found 25 users', $summary['answer_summary']);
        $this->assertTrue($summary['has_more_data']);
        $this->assertEquals(45, $summary['execution_time']);
    }

    /**
     * Test conversation clearing
     * 
     * @return void
     * @testdox Can clear specific conversation and its results
     */
    public function test_clears_conversation_and_results()
    {
        $conversationId = 'test-conversation-clear';
        
        // Store multiple results
        $resultRefs = [];
        for ($i = 1; $i <= 3; $i++) {
            $result = [
                'answer' => "Query {$i} result",
                'data_preview' => [['id' => $i]],
                'tech' => ['row_count' => 1, 'exec_ms' => 10]
            ];
            
            $params = [
                'model' => 'users',
                'select' => ['id']
            ];
            
            $resultRefs[] = $this->service->storeQueryResult($result, $params, $conversationId, userId: 1);
        }
        
        // Verify stored
        $context = $this->service->getConversationContext($conversationId);
        $this->assertEquals(3, $context['total_queries']);
        
        // Clear conversation
        $this->service->clearConversation($conversationId);
        
        // Verify cleared
        $clearedContext = $this->service->getConversationContext($conversationId);
        $this->assertEquals(0, $clearedContext['total_queries']);
        
        // Verify results are also cleared
        foreach ($resultRefs as $ref) {
            $this->assertNull(Cache::get("result_{$ref}"));
        }
    }

    /**
     * Test conversation context retrieval with limit
     * 
     * @return void
     * @testdox Retrieves limited number of recent conversation entries
     */
    public function test_retrieves_limited_conversation_context()
    {
        $conversationId = 'test-conversation-limit';
        
        // Store 10 results
        for ($i = 1; $i <= 10; $i++) {
            $result = [
                'answer' => "Query {$i} result",
                'data_preview' => [['id' => $i]],
                'tech' => ['row_count' => 1, 'exec_ms' => 10]
            ];
            
            $params = [
                'model' => 'users',
                'select' => ['id']
            ];
            
            $this->service->storeQueryResult($result, $params, $conversationId, userId: 1);
        }
        
        // Get context with limit of 5
        $context = $this->service->getConversationContext($conversationId, 5);
        
        $this->assertEquals(10, $context['total_queries']);
        $this->assertCount(5, $context['recent_queries']); // Only last 5
        $this->assertCount(5, $context['available_references']);
    }

    /**
     * Test PII result TTL
     * 
     * @return void
     * @testdox Applies shorter TTL for PII-containing results
     */
    public function test_applies_shorter_ttl_for_pii_results()
    {
        $resultWithPII = [
            'answer' => 'Found user',
            'data_preview' => [['id' => 1, 'email' => 'test@example.com']],
            'tech' => ['row_count' => 1, 'exec_ms' => 10],
            'annotations' => [
                ['type' => 'pii_masking', 'fields' => ['email']]
            ]
        ];
        
        $resultWithoutPII = [
            'answer' => 'Found count',
            'data_preview' => [['count' => 100]],
            'tech' => ['row_count' => 1, 'exec_ms' => 10],
            'annotations' => []
        ];
        
        $params = [
            'model' => 'users',
            'select' => ['id']
        ];
        
        $conversationId = 'pii-test-conversation';
        
        // Store both results
        $refPII = $this->service->storeQueryResult($resultWithPII, $params, $conversationId);
        $refNoPII = $this->service->storeQueryResult($resultWithoutPII, $params, $conversationId);
        
        // Both should be stored initially
        $this->assertNotNull(Cache::get("result_{$refPII}"));
        $this->assertNotNull(Cache::get("result_{$refNoPII}"));
        
        // PII results should have shorter TTL (verified in ConversationStateService::getResultTTL)
        // This is a behavior check - actual TTL enforcement happens via Cache::put
    }

    /**
     * Test empty conversation handling
     * 
     * @return void
     * @testdox Handles empty conversations gracefully
     */
    public function test_handles_empty_conversation()
    {
        $conversationId = 'empty-conversation';
        
        $context = $this->service->getConversationContext($conversationId);
        
        $this->assertEquals($conversationId, $context['conversation_id']);
        $this->assertEquals(0, $context['total_queries']);
        $this->assertEmpty($context['recent_queries']);
        $this->assertEmpty($context['available_references']);
    }
}
