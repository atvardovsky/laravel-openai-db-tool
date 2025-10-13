<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Tests;

use Atvardovsky\LaravelOpenAIDBTool\QueryService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Comprehensive Test Suite for QueryService
 * 
 * Tests all aspects of the secure database query functionality including:
 * - Basic query execution and response format
 * - Security validations and access controls
 * - PII masking and data protection
 * - Multi-tenant data isolation
 * - Query operators and conditions
 * - Pagination and ordering
 * - Error handling and validation
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Tests
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @group Database Tools Tests
 * @group Query Service Tests
 * 
 * @testdox QueryService security and functionality tests
 * 
 * @coversDefaultClass \Atvardovsky\LaravelOpenAIDBTool\QueryService
 */
class QueryServiceTest extends TestCase
{
    /**
     * QueryService instance for testing
     * 
     * @var QueryService Instance used across all test methods
     */
    private QueryService $queryService;

    /**
     * Set up test environment and data
     * 
     * Initializes the QueryService and seeds the database with test data
     * to ensure consistent testing conditions across all test methods.
     * 
     * @return void
     * 
     * @testdox Initialize QueryService and seed test data
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->queryService = new QueryService();
        $this->seedTestData();
    }

    /**
     * Seed database with test data
     * 
     * Creates sample users and orders across multiple tenants with various
     * statuses and dates to support comprehensive testing scenarios including:
     * - Multi-tenant data isolation
     * - PII masking validation  
     * - Date filtering requirements
     * - Query condition testing
     * 
     * @return void
     * 
     * @testdox Populate database with multi-tenant test data
     */
    private function seedTestData()
    {
        $now = Carbon::now();
        
        DB::table('users')->insert([
            [
                'name' => 'John Doe',
                'email' => 'john.doe@example.com',
                'status' => 'active',
                'tenant_id' => 'tenant-1',
                'created_at' => $now->copy()->subDays(5),
                'updated_at' => $now->copy()->subDays(5),
            ],
            [
                'name' => 'Jane Smith',
                'email' => 'jane.smith@example.com',
                'status' => 'inactive',
                'tenant_id' => 'tenant-1',
                'created_at' => $now->copy()->subDays(3),
                'updated_at' => $now->copy()->subDays(3),
            ],
            [
                'name' => 'Bob Wilson',
                'email' => 'bob.wilson@example.com',
                'status' => 'active',
                'tenant_id' => 'tenant-2',
                'created_at' => $now->copy()->subDays(1),
                'updated_at' => $now->copy()->subDays(1),
            ]
        ]);

        DB::table('orders')->insert([
            [
                'order_number' => 'ORD-001',
                'total_amount' => 99.99,
                'status' => 'completed',
                'order_date' => $now->copy()->subDays(4),
                'tenant_id' => 'tenant-1',
                'customer_id' => 1,
                'created_at' => $now->copy()->subDays(4),
                'updated_at' => $now->copy()->subDays(4),
            ],
            [
                'order_number' => 'ORD-002',
                'total_amount' => 149.99,
                'status' => 'pending',
                'order_date' => $now->copy()->subDays(2),
                'tenant_id' => 'tenant-1',
                'customer_id' => 2,
                'created_at' => $now->copy()->subDays(2),
                'updated_at' => $now->copy()->subDays(2),
            ]
        ]);
    }

    /**
     * Test basic query execution with required parameters
     * 
     * Validates that the QueryService can execute a simple query with
     * mandatory tenant and date filters, returning the expected unified
     * response structure with correct data counts.
     * 
     * @return void
     * 
     * @test
     * @testdox Execute basic query with tenant and date filtering
     * @covers ::execute
     * @covers ::validateParams  
     * @covers ::buildQuery
     * @covers ::formatResponse
     */
    public function test_basic_query_execution()
    {
        $params = [
            'model' => 'users',
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => Carbon::now()->subDays(10)->toDateString()]
            ]
        ];

        $result = $this->queryService->execute($params);

        $this->assertArrayHasKey('answer', $result);
        $this->assertArrayHasKey('data_preview', $result);
        $this->assertArrayHasKey('tech', $result);
        $this->assertEquals(3, $result['tech']['row_count']);
    }

    public function test_query_with_select_fields()
    {
        $params = [
            'model' => 'users',
            'select' => ['id', 'name'],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => Carbon::now()->subDays(10)->toDateString()]
            ]
        ];

        $result = $this->queryService->execute($params);

        $this->assertCount(3, $result['data_preview']);
        foreach ($result['data_preview'] as $row) {
            $this->assertArrayHasKey('id', $row);
            $this->assertArrayHasKey('name', $row);
            $this->assertArrayNotHasKey('email', $row);
        }
    }

    /**
     * Test PII masking functionality for email addresses
     * 
     * Verifies that email addresses are properly masked while preserving
     * the domain part for data utility. This test ensures sensitive
     * personally identifiable information is protected in query results.
     * 
     * @return void
     * 
     * @test
     * @testdox PII masking protects email addresses while preserving domain
     * @covers ::execute
     * @covers ::applyPIIMasking
     * @covers ::formatResponse
     * 
     * @security Validates PII protection mechanisms
     */
    public function test_pii_masking_for_email()
    {
        $params = [
            'model' => 'users',
            'select' => ['name', 'email'],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => Carbon::now()->subDays(10)->toDateString()]
            ]
        ];

        $result = $this->queryService->execute($params);

        $this->assertCount(3, $result['data_preview']);
        foreach ($result['data_preview'] as $row) {
            $this->assertStringContainsString('*', $row['email']);
            $this->assertStringContainsString('@', $row['email']);
        }
    }

    public function test_where_conditions_with_different_operators()
    {
        $testCases = [
            ['operator' => '=', 'value' => 'active', 'expectedCount' => 2, 'field' => 'status'],
            ['operator' => '!=', 'value' => 'active', 'expectedCount' => 1, 'field' => 'status'],
            ['operator' => 'IN', 'value' => ['active', 'inactive'], 'expectedCount' => 3, 'field' => 'status'],
            ['operator' => 'LIKE', 'value' => 'John', 'expectedCount' => 1, 'field' => 'name'],
            ['operator' => 'STARTS_WITH', 'value' => 'John', 'expectedCount' => 1, 'field' => 'name'],
        ];

        foreach ($testCases as $testCase) {
            $params = [
                'model' => 'users',
                'where' => [
                    ['field' => 'created_at', 'operator' => '>=', 'value' => Carbon::now()->subDays(10)->toDateString()],
                    ['field' => $testCase['field'], 'operator' => $testCase['operator'], 'value' => $testCase['value']]
                ]
            ];

            $result = $this->queryService->execute($params);
            $this->assertEquals($testCase['expectedCount'], $result['tech']['row_count'], 
                "Failed for operator: {$testCase['operator']}");
        }
    }

    public function test_order_by_functionality()
    {
        $params = [
            'model' => 'users',
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => Carbon::now()->subDays(10)->toDateString()]
            ],
            'order' => [
                'field' => 'created_at',
                'direction' => 'DESC'
            ]
        ];

        $result = $this->queryService->execute($params);

        $this->assertCount(3, $result['data_preview']);
        
        $firstRowDate = Carbon::parse($result['data_preview'][0]['created_at']);
        $secondRowDate = Carbon::parse($result['data_preview'][1]['created_at']);
        $this->assertTrue($firstRowDate->greaterThan($secondRowDate));
    }

    public function test_limit_and_offset()
    {
        $params = [
            'model' => 'users',
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => Carbon::now()->subDays(10)->toDateString()]
            ],
            'limit' => 1,
            'offset' => 1
        ];

        $result = $this->queryService->execute($params);

        $this->assertEquals(1, count($result['data_preview']));
        $this->assertEquals(1, $result['tech']['row_count']);
    }

    public function test_missing_date_filter_throws_exception()
    {
        $params = [
            'model' => 'users'
        ];

        $result = $this->queryService->execute($params);
        
        $this->assertStringContainsString('Date filter is required', $result['answer']);
    }

    public function test_invalid_model_throws_exception()
    {
        $params = [
            'model' => 'invalid_model',
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => Carbon::now()->subDays(10)->toDateString()]
            ]
        ];

        $result = $this->queryService->execute($params);
        
        $this->assertStringContainsString('not whitelisted', $result['answer']);
    }

    public function test_invalid_field_throws_exception()
    {
        $params = [
            'model' => 'users',
            'select' => ['invalid_field'],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => Carbon::now()->subDays(10)->toDateString()]
            ]
        ];

        $result = $this->queryService->execute($params);
        
        $this->assertStringContainsString('not allowed', $result['answer']);
    }

    public function test_invalid_operator_throws_exception()
    {
        $params = [
            'model' => 'users',
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => Carbon::now()->subDays(10)->toDateString()],
                ['field' => 'name', 'operator' => 'INVALID_OP', 'value' => 'test']
            ]
        ];

        $result = $this->queryService->execute($params);
        
        $this->assertStringContainsString('not allowed', $result['answer']);
    }

    public function test_limit_exceeds_maximum()
    {
        $params = [
            'model' => 'users',
            'limit' => 2000,
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => Carbon::now()->subDays(10)->toDateString()]
            ]
        ];

        $result = $this->queryService->execute($params);
        
        $this->assertStringContainsString('cannot exceed', $result['answer']);
    }

    public function test_response_structure()
    {
        $params = [
            'model' => 'users',
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => Carbon::now()->subDays(10)->toDateString()]
            ]
        ];

        $result = $this->queryService->execute($params);

        $this->assertArrayHasKey('answer', $result);
        $this->assertArrayHasKey('data_preview', $result);
        $this->assertArrayHasKey('highlights', $result);
        $this->assertArrayHasKey('context', $result);
        $this->assertArrayHasKey('annotations', $result);
        $this->assertArrayHasKey('warnings', $result);
        $this->assertArrayHasKey('tech', $result);

        $tech = $result['tech'];
        $this->assertArrayHasKey('row_count', $tech);
        $this->assertArrayHasKey('truncated', $tech);
        $this->assertArrayHasKey('exec_ms', $tech);
        $this->assertArrayHasKey('audit_id', $tech);
        $this->assertArrayHasKey('schema_version', $tech);
        
        $this->assertEquals('1.0', $tech['schema_version']);
        $this->assertIsNumeric($tech['exec_ms']);
        $this->assertIsString($tech['audit_id']);
    }

    public function test_between_operator()
    {
        // Verify data exists first
        $allOrders = DB::table('orders')->where('tenant_id', 'tenant-1')->get();
        $this->assertCount(2, $allOrders, 'Should have 2 orders seeded for tenant-1');
        
        $params = [
            'model' => 'orders',
            'where' => [
                ['field' => 'order_date', 'operator' => '>=', 'value' => Carbon::now()->subDays(10)->toDateString()],
                ['field' => 'total_amount', 'operator' => 'BETWEEN', 'value' => [50, 150]]
            ]
        ];

        $result = $this->queryService->execute($params);

        $this->assertEquals(2, $result['tech']['row_count']);
    }

}
