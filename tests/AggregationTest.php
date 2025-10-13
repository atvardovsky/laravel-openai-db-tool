<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Tests;

use Atvardovsky\LaravelOpenAIDBTool\QueryService;
use Illuminate\Support\Facades\DB;

/**
 * Test aggregation functionality
 */
class AggregationTest extends TestCase
{
    /**
     * @test
     */
    public function it_can_count_records()
    {
        // Seed test data
        DB::table('users')->insert([
            ['name' => 'User 1', 'email' => 'user1@test.com', 'status' => 'active', 'tenant_id' => 'tenant-1', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'User 2', 'email' => 'user2@test.com', 'status' => 'active', 'tenant_id' => 'tenant-1', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'User 3', 'email' => 'user3@test.com', 'status' => 'inactive', 'tenant_id' => 'tenant-1', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $queryService = new QueryService();
        
        $result = $queryService->execute([
            'model' => 'users',
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => now()->subDay()->toDateString()]
            ],
            'aggregate' => [
                ['function' => 'COUNT', 'field' => '*', 'alias' => 'user_count']
            ]
        ]);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('data_preview', $result);
        $this->assertCount(1, $result['data_preview']);
        $this->assertEquals(3, $result['data_preview'][0]['user_count']);
    }

    /**
     * @test
     */
    public function it_can_group_by_field()
    {
        // Seed test data
        DB::table('users')->insert([
            ['name' => 'User 1', 'email' => 'user1@test.com', 'status' => 'active', 'tenant_id' => 'tenant-1', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'User 2', 'email' => 'user2@test.com', 'status' => 'active', 'tenant_id' => 'tenant-1', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'User 3', 'email' => 'user3@test.com', 'status' => 'inactive', 'tenant_id' => 'tenant-1', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $queryService = new QueryService();
        
        $result = $queryService->execute([
            'model' => 'users',
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => now()->subDay()->toDateString()]
            ],
            'aggregate' => [
                ['function' => 'COUNT', 'field' => '*', 'alias' => 'count']
            ],
            'group_by' => ['status']
        ]);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('data_preview', $result);
        $this->assertCount(2, $result['data_preview']);
    }

    /**
     * @test
     */
    public function it_can_calculate_sum()
    {
        // Seed test data
        DB::table('orders')->insert([
            ['order_number' => 'ORD001', 'total_amount' => 100.00, 'status' => 'completed', 'order_date' => now(), 'tenant_id' => 'tenant-1', 'customer_id' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['order_number' => 'ORD002', 'total_amount' => 200.00, 'status' => 'completed', 'order_date' => now(), 'tenant_id' => 'tenant-1', 'customer_id' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['order_number' => 'ORD003', 'total_amount' => 150.00, 'status' => 'pending', 'order_date' => now(), 'tenant_id' => 'tenant-1', 'customer_id' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $queryService = new QueryService();
        
        $result = $queryService->execute([
            'model' => 'orders',
            'where' => [
                ['field' => 'order_date', 'operator' => '>=', 'value' => now()->subDay()->toDateString()]
            ],
            'aggregate' => [
                ['function' => 'SUM', 'field' => 'total_amount', 'alias' => 'total_revenue']
            ]
        ]);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('data_preview', $result);
        $this->assertEquals(450.00, $result['data_preview'][0]['total_revenue']);
    }

    /**
     * @test
     */
    public function it_validates_aggregate_functions()
    {
        $queryService = new QueryService();
        
        $result = $queryService->execute([
            'model' => 'users',
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => now()->subDay()->toDateString()]
            ],
            'aggregate' => [
                ['function' => 'INVALID', 'field' => 'id']
            ]
        ]);
        
        $this->assertStringContainsString('Aggregate function \'INVALID\' is not allowed', $result['answer']);
    }

    /**
     * @test
     */
    public function it_validates_aggregate_fields()
    {
        $queryService = new QueryService();
        
        $result = $queryService->execute([
            'model' => 'users',
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => now()->subDay()->toDateString()]
            ],
            'aggregate' => [
                ['function' => 'COUNT', 'field' => 'invalid_field']
            ]
        ]);
        
        $this->assertStringContainsString('Field \'invalid_field\' is not allowed', $result['answer']);
    }
}
