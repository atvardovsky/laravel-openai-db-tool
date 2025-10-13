<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Tests;

use Atvardovsky\LaravelOpenAIDBTool\DBToolServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as BaseTestCase;

/**
 * Base Test Case for Laravel OpenAI DB Tool
 * 
 * Provides the foundation for all package tests including:
 * - Laravel test environment setup
 * - Database schema creation and migration
 * - Configuration management for testing
 * - Package provider registration
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Tests
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @group Database Tools Tests
 * 
 * @testdox Base test case with database schema and configuration setup
 */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * Set up the test environment before each test
     * 
     * Initializes the Laravel application, refreshes the database,
     * and sets up the test schema for consistent testing conditions.
     * 
     * @return void
     * 
     * @testdox Initialize test environment with fresh database
     */
    protected function setUp(): void
    {
        parent::setUp();
        
        $this->setUpDatabase();
    }

    /**
     * Get the package providers for testing
     * 
     * Registers the DBToolServiceProvider to ensure the package
     * is properly loaded and configured during tests.
     * 
     * @param \Illuminate\Foundation\Application $app Laravel application instance
     * @return array<string> Array of service provider class names
     */
    protected function getPackageProviders($app)
    {
        return [
            DBToolServiceProvider::class,
        ];
    }

    /**
     * Configure the testing environment
     * 
     * Sets up the database connection, configures whitelisted models,
     * and defines security settings for comprehensive testing scenarios.
     * Uses SQLite in-memory database for fast, isolated tests.
     * 
     * @param \Illuminate\Foundation\Application $app Laravel application instance
     * @return void
     */
    protected function getEnvironmentSetUp($app)
    {
        // Configure SQLite in-memory database for fast testing
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        // Configure ai_responses for AIResponsesService dependency
        $app['config']->set('ai_responses', [
            'default_provider' => 'openai',
            'providers' => [
                'openai' => [
                    'api_key' => env('OPENAI_API_KEY', 'test-key'),
                    'model' => 'gpt-4',
                ],
            ],
        ]);

        // Mock AIResponsesService for testing (dependency from laravel-openai-responses)
        $app->singleton(\Atvardovsky\LaravelOpenAIResponses\Services\AIResponsesService::class, function ($app) {
            return \Mockery::mock(\Atvardovsky\LaravelOpenAIResponses\Services\AIResponsesService::class)
                ->makePartial()
                ->shouldIgnoreMissing();
        });

        // Enable security features for testing
        $app['config']->set('db_tool.security', [
            'require_date_filter' => true,
            'max_limit' => 1000,
            'default_limit' => 100,
            'max_date_range_days' => 90,
            'max_in_values' => 1000,  // For testing excessive IN values (test uses 1001)
            'max_offset' => 10000,
            'allowed_operators' => ['=', '!=', '>', '>=', '<', '<=', 'IN', 'BETWEEN', 'LIKE', 'STARTS_WITH', 'ENDS_WITH'],
            'safe_date_operators' => ['>=', '>', 'BETWEEN'],
            'allowed_aggregates' => ['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'],
            'max_group_by_fields' => 5,
        ]);

        // Configure test models with security settings
        $app['config']->set('db_tool.whitelisted_models', [
            'users' => [
                'table' => 'users',
                'model' => \stdClass::class,
                'date_field' => 'created_at',
                'allowed_fields' => [
                    'id',
                    'name',
                    'email',
                    'created_at',
                    'updated_at',
                    'tenant_id',
                    'status'
                ],
                'pii_fields' => [
                    'email' => 'email'
                ]
            ],
            'orders' => [
                'table' => 'orders',
                'model' => \stdClass::class,
                'date_field' => 'order_date',
                'allowed_fields' => [
                    'id',
                    'order_number',
                    'total_amount',
                    'status',
                    'order_date',
                    'tenant_id',
                    'customer_id'
                ],
                'pii_fields' => []
            ],
            'payments' => [
                'table' => 'payments',
                'model' => \stdClass::class,
                'date_field' => 'created_at',
                'allowed_fields' => [
                    'id',
                    'amount_cents',
                    'status',
                    'tenant_id',
                    'created_at',
                    'updated_at'
                ],
                'pii_fields' => []
            ]
        ]);
    }

    /**
     * Create database schema for testing
     * 
     * Creates test tables with appropriate fields to support
     * comprehensive testing of query functionality, security features,
     * and PII masking capabilities.
     * 
     * @return void
     * 
     * @testdox Create test database schema with users and orders tables
     */
    protected function setUpDatabase()
    {
        // Create users table for authentication and PII testing
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('status')->default('active');
            $table->string('tenant_id');
            $table->timestamps();
        });

        // Create orders table for business data testing
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number');
            $table->decimal('total_amount', 10, 2);
            $table->string('status');
            $table->datetime('order_date');
            $table->string('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->timestamps();
        });

        // Create payments table for security testing
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->integer('amount_cents');
            $table->string('status');
            $table->string('tenant_id');
            $table->timestamps();
        });
    }
}
