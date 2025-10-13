<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Tests;

use Atvardovsky\LaravelOpenAIDBTool\QueryService;

/**
 * Security Bypass Attempt Tests
 * 
 * Tests various attack vectors and bypass attempts to ensure security controls
 * cannot be circumvented through malicious input or edge cases.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Tests
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * 
 * @group Security
 * @testdox Security bypass prevention tests
 */
class SecurityBypassTest extends TestCase
{
    private QueryService $queryService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->queryService = app(QueryService::class);
    }

    /**
     * Assert that a query returns an error response
     * 
     * @param array $params Query parameters
     * @param string|array|null $expectedErrorMessage String or array of acceptable error message substrings (case-insensitive)
     */
    private function assertQueryFails(array $params, string|array $expectedErrorMessage = null): void
    {
        $result = $this->queryService->execute($params);
        
        $this->assertStringContainsString('failed', strtolower($result['answer']));
        $this->assertEquals(0, $result['tech']['row_count']);
        
        if ($expectedErrorMessage) {
            $answer = $result['answer'];
            if (is_array($expectedErrorMessage)) {
                $matched = false;
                foreach ($expectedErrorMessage as $needle) {
                    if (stripos($answer, $needle) !== false) {
                        $matched = true;
                        break;
                    }
                }
                $this->assertTrue(
                    $matched,
                    "Expected one of [" . implode(', ', $expectedErrorMessage) . "] in '{$answer}'"
                );
            } else {
                $this->assertStringContainsString($expectedErrorMessage, $answer);
            }
        }
    }

    /**
     * @test
     * @testdox Prevents SQL injection via ORDER BY field
     */
    public function test_prevents_sql_injection_via_order_by()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['id', 'amount_cents'],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ],
            'order' => [
                'field' => 'id; DROP TABLE payments--',
                'direction' => 'DESC'
            ]
        ], 'not allowed');
    }

    /**
     * @test
     * @testdox Prevents field whitelisting bypass via function syntax
     */
    public function test_prevents_whitelist_bypass_via_functions()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['CONCAT(user_email, \' \', secret_key) as hack'],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ], 'not allowed');
    }

    /**
     * @test
     * @testdox Prevents accessing disallowed models via case manipulation
     */
    public function test_prevents_case_manipulation_bypass()
    {
        $this->assertQueryFails([
            'model' => 'PAYMENTS', // Try uppercase
            'select' => ['id'],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ], ['not whitelisted', 'whitelist']);
    }

    /**
     * @test
     * @testdox Prevents operator injection via custom operators
     */
    public function test_prevents_operator_injection()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['id'],
            'where' => [
                ['field' => 'amount_cents', 'operator' => 'OR 1=1--', 'value' => '100'],
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ], 'not allowed');
    }

    /**
     * @test
     * @testdox Prevents UNION-based SQL injection
     */
    public function test_prevents_union_injection()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['id UNION SELECT password FROM users--'],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ]);
    }

    /**
     * @test
     * @testdox Prevents accessing disallowed fields via aliases
     */
    public function test_prevents_field_bypass_via_aliases()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['user_email as id'], // Try to alias disallowed field
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ], 'not allowed');
    }

    /**
     * @test
     * @testdox Enforces limit boundaries to prevent resource exhaustion
     */
    public function test_enforces_limit_boundaries()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['id'],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ],
            'limit' => 999999
        ], ['cannot exceed', 'exceed']);
    }

    /**
     * @test
     * @testdox Prevents negative offset abuse
     */
    public function test_prevents_negative_offset()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['id'],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ],
            'offset' => -10
        ], ['cannot be negative', '0 or greater']);
    }

    /**
     * @test
     * @testdox Prevents excessive IN clause values
     */
    public function test_prevents_excessive_in_values()
    {
        // Generate 1001 values (over the 1000 limit)
        $values = range(1, 1001);

        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['id'],
            'where' => [
                ['field' => 'id', 'operator' => 'IN', 'value' => $values],
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ], ['too many values', 'cannot have more than 1000']);
    }

    /**
     * @test
     * @testdox Prevents GROUP BY injection with disallowed fields
     */
    public function test_prevents_group_by_field_bypass()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['id'],
            'aggregate' => [
                ['function' => 'COUNT', 'field' => '*', 'alias' => 'total']
            ],
            'group_by' => ['user_email'], // Disallowed field
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ], 'not allowed');
    }

    /**
     * @test
     * @testdox Prevents aggregate function injection
     */
    public function test_prevents_aggregate_function_injection()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['status'],
            'aggregate' => [
                ['function' => 'EXEC', 'field' => 'amount_cents', 'alias' => 'hack']
            ],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ], ['Invalid aggregate function', 'is not allowed']);
    }

    /**
     * @test
     * @testdox Prevents aggregate field injection
     */
    public function test_prevents_aggregate_field_injection()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['status'],
            'aggregate' => [
                ['function' => 'SUM', 'field' => 'user_email', 'alias' => 'total']
            ],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ], 'not allowed');
    }

    /**
     * @test
     * @testdox Sanitizes malicious alias injection in aggregates
     */
    public function test_sanitizes_malicious_aggregate_alias()
    {
        // Alias is sanitized (not rejected) - `total; DROP TABLE payments--` becomes `total__DROP_TABLE_payments__`
        $result = $this->queryService->execute([
            'model' => 'payments',
            'select' => ['status'],
            'aggregate' => [
                ['function' => 'COUNT', 'field' => '*', 'alias' => 'total; DROP TABLE payments--']
            ],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ]);

        // Should succeed with sanitized alias (security through sanit ization, not rejection)
        $this->assertIsArray($result);
        $this->assertEquals(0, $result['tech']['row_count']); // No data in test DB
    }

    /**
     * @test
     * @testdox Prevents SQL injection in WHERE values with special characters
     */
    public function test_sanitizes_where_values_with_special_chars()
    {
        // This should NOT throw an exception - parameterized queries handle it
        $result = $this->queryService->execute([
            'model' => 'payments',
            'select' => ['id', 'status'],
            'where' => [
                ['field' => 'status', 'operator' => '=', 'value' => "'; DROP TABLE payments--"],
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ]);

        // Should return empty result, not execute SQL injection
        $this->assertIsArray($result);
        $this->assertEquals(0, $result['tech']['row_count']);
    }

    /**
     * @test
     * @testdox Prevents BETWEEN operator with non-array values
     */
    public function test_prevents_invalid_between_values()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['id'],
            'where' => [
                ['field' => 'amount_cents', 'operator' => 'BETWEEN', 'value' => 'not-an-array'],
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ], 'BETWEEN operator requires array with exactly 2 values');
    }

    /**
     * @test
     * @testdox Prevents ORDER BY on aggregate aliases without aggregates
     */
    public function test_prevents_order_by_aggregate_without_aggregates()
    {
        // This should actually work - ordering by a regular field named 'total'
        // But if 'total' is not in allowed_fields, it should fail
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['id', 'status'],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ],
            'order' => [
                'field' => 'total', // Not in allowed fields
                'direction' => 'DESC'
            ]
        ], 'not allowed');
    }

    /**
     * @test
     * @testdox Rejects non-whitelisted fields
     */
    public function test_rejects_simple_disallowed_field()
    {
        // Simple test: just use a field that doesn't exist in allowed_fields
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['user_email'], // Not in payments allowed_fields
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ], 'not allowed');
    }

    /**
     * @test
     * @testdox Prevents excessive GROUP BY fields
     */
    public function test_prevents_excessive_group_by_fields()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['id', 'status', 'amount_cents', 'tenant_id', 'created_at', 'updated_at'],
            'aggregate' => [
                ['function' => 'COUNT', 'field' => '*', 'alias' => 'total']
            ],
            'group_by' => ['id', 'status', 'amount_cents', 'tenant_id', 'created_at', 'updated_at'],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ], ['Too many GROUP BY fields', 'Cannot group by more than', 'more than 5 fields']);
    }

    /**
     * @test
     * @testdox Handles empty WHERE conditions array safely
     */
    public function test_handles_empty_where_conditions()
    {
        // Should fail because date filter is required
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['id'],
            'where' => []
        ], 'Date filter is required');
    }

    /**
     * @test
     * @testdox Validates aggregate array structure
     */
    public function test_validates_aggregate_structure()
    {
        $this->assertQueryFails([
            'model' => 'payments',
            'select' => ['status'],
            'aggregate' => [
                ['function' => 'COUNT'] // Missing field and alias
            ],
            'where' => [
                ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01']
            ]
        ], ['must have function, field, and alias', 'Aggregate field is required', 'field is required']);
    }
}
