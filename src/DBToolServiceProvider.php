<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool;

use Atvardovsky\LaravelOpenAIDBTool\QueryService;
use Atvardovsky\LaravelOpenAIResponses\Services\ToolRegistry;
use Illuminate\Support\ServiceProvider;

/**
 * Database Tool Service Provider
 * 
 * Provides secure database querying capabilities for Laravel OpenAI Responses Core package.
 * Registers the db.query tool with comprehensive security controls, PII masking, and audit logging.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @api
 * @group Database Tools
 * 
 * @security This service provider implements strict security controls including:
 *           - Date filtering requirements to prevent full table scans
 *           - Field whitelisting to control data exposure
 *           - PII masking for sensitive information
 */
class DBToolServiceProvider extends ServiceProvider
{
    /**
     * Register services in the container
     * 
     * Merges package configuration and registers the QueryService as a singleton.
     * This method is called early in the Laravel bootstrap process.
     * 
     * @return void
     * 
     * @throws \RuntimeException If configuration cannot be loaded
     */
    public function register(): void
    {
        // Merge the package configuration with the application's published config
        $this->mergeConfigFrom(
            __DIR__ . '/../config/db_tool.php',
            'db_tool'
        );

        // Register PII masking service with configuration
        $this->app->singleton(Services\PiiMaskingService::class, function ($app) {
            return new Services\PiiMaskingService(
                $app,
                config('db_tool.pii_masking', [])
            );
        });

        // Register Token Counting Service
        $this->app->singleton(Services\TokenCountingService::class);

        // Register Conversation Summarization Service
        $this->app->singleton(Services\ConversationSummarizationService::class);

        // Register ConversationStateService
        $this->app->singleton(Services\ConversationStateService::class, function ($app) {
            return new Services\ConversationStateService(
                config('db_tool.memory', []),
                $app->make(Services\TokenCountingService::class),
                $app->make(Services\ConversationSummarizationService::class)
            );
        });

        // Register ConversationAwareQueryHelper
        $this->app->singleton(Services\ConversationAwareQueryHelper::class);

        // Register QueryService as singleton to maintain performance and state consistency
        $this->app->singleton(QueryService::class);

        // Register DatabaseSchemaService
        $this->app->singleton(Services\DatabaseSchemaService::class, function ($app) {
            return new Services\DatabaseSchemaService(config('db_tool', []));
        });
    }

    /**
     * Bootstrap services after all providers have been registered
     * 
     * Publishes configuration files and registers the database query tool
     * with the OpenAI Responses Core tool registry if enabled.
     * 
     * @return void
     * 
     * @throws \RuntimeException If tool registration fails
     */
    public function boot(): void
    {
        // Publish the configuration file for user customization
        $this->publishes([
            __DIR__ . '/../config/db_tool.php' => config_path('db_tool.php'),
        ], 'config');

        // Publish migrations with custom tag
        $this->publishes([
            __DIR__ . '/../database/migrations/' => database_path('migrations'),
        ], 'db-tool-migrations');

        // Load migrations from package (auto-migration support)
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        // Register the database query tool if enabled in configuration
        if (config('db_tool.enabled', true)) {
            $this->registerDBQueryTool();
        }

        // Register console commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\Commands\ExportSchemaCommand::class,
                Console\Commands\CleanupMemoryCommand::class,
            ]);
        }
    }

    /**
     * Register the db.query tool with OpenAI Responses Core
     * 
     * Configures the tool schema with comprehensive parameter validation,
     * security constraints, and execution callback. This tool provides
     * a secure DSL for database queries with built-in safety measures.
     * 
     * @return void
     * 
     * @throws \RuntimeException If ToolRegistry is not available
     * @throws \InvalidArgumentException If tool registration fails
     * 
     * @apiResource Database Query Tool
     * @apiName db.query
     * @apiDescription Execute safe SELECT queries with security controls
     * @apiVersion 1.0.0
     * 
     * @apiParam {string} model Database model/table name (must be whitelisted)
     * @apiParam {string[]} [select] Array of field names to select (optional, defaults to all allowed fields)
     * @apiParam {object[]} [where] Array of WHERE conditions with field, operator, and value
     * @apiParam {object} [order] ORDER BY clause with field and direction (ASC/DESC)
     * @apiParam {integer} [limit] Maximum number of results (max: 1000, default: 100)
     * @apiParam {integer} [offset] Number of results to skip for pagination
     * 
     * @apiParamExample {json} Basic Query
     * {
     *   "model": "users",
     *   "select": ["id", "name", "email"],
     *   "where": [
     *     {"field": "status", "operator": "=", "value": "active"},
     *     {"field": "created_at", "operator": ">=", "value": "2024-01-01"}
     *   ],
     *   "order": {"field": "created_at", "direction": "DESC"},
     *   "limit": 50
     * }
     * 
     * @apiSuccess {string} answer Human-readable summary of query results
     * @apiSuccess {object[]} data_preview Array of result rows (up to 10 for preview)
     * @apiSuccess {object[]} highlights Key query conditions and filters applied
     * @apiSuccess {string} context Description of query execution context
     * @apiSuccess {object[]} annotations Metadata about security measures and PII masking
     * @apiSuccess {object[]} warnings Any warnings about query execution or results
     * @apiSuccess {object} tech Technical metadata including execution time and audit ID
     * 
     * @apiSuccessExample {json} Success Response
     * {
     *   "answer": "Found 25 active users created after 2024-01-01",
     *   "data_preview": [
     *     {"id": 1, "name": "John Doe", "email": "jo***@example.com"}
     *   ],
     *   "highlights": [
     *     {"field": "status", "condition": "=", "value": "active"}
     *   ],
     *   "context": "Query executed on users table",
     *   "annotations": [
     *     {"type": "pii_masking", "message": "Email fields masked for privacy"}
     *   ],
     *   "warnings": [],
     *   "tech": {
     *     "row_count": 25,
     *     "exec_ms": 42.5,
     *     "audit_id": "uuid-here"
     *   }
     * }
     * 
     * @apiError {string} answer Error message describing what went wrong
     * @apiError {object[]} warnings Array of warning objects with error details
     * 
     * @apiErrorExample {json} Validation Error
     * {
     *   "answer": "Query failed: Field 'password' is not allowed for model 'users'",
     *   "data_preview": [],
     *   "warnings": [
     *     {"type": "execution_failed", "message": "Field validation error"}
     *   ]
     * }
     */
    private function registerDBQueryTool(): void
    {
        $toolRegistry = app(ToolRegistry::class);
        
        $toolRegistry->register('db_query', [
            'name' => 'db_query',
            'description' => 'Execute safe SELECT queries on the database with security controls and PII masking. 

IMPORTANT: Before using this tool, you should search for and read the database schema documentation files to understand:
- Available models/tables and their business purpose
- Field descriptions and data types
- Relationships between tables
- Common query patterns and examples
- PII fields that will be automatically masked

CRITICAL: When user asks questions like "what is", "which is", "who is", you MUST return NAMES/DESCRIPTIONS, not just counts or IDs!
- User asks "what is the most popular payment system" → MUST return payment provider NAME + count, not just count
- User asks "who buys the most" → MUST return user NAME + amount, not just amount
- User asks "which product sells best" → MUST return product NAME + sales, not just sales
- ALWAYS include descriptive fields (name, title, description) in SELECT when using aggregates
- If base table lacks descriptive fields, use JOINs to get them from related tables
- Example: payments table has provider_id → JOIN payment_providers to get provider name

CRITICAL - YOUR RESPONSIBILITY TO FULFILL USER REQUEST:
You are FULLY RESPONSIBLE for completing the user\'s request. This means:
- If user asks MULTIPLE questions ("most popular product, worst product, best seller") → Make MULTIPLE tool calls in ONE response
- If user asks for large datasets that exceed limits → Use pagination (limit/offset) to retrieve ALL data needed
- If query returns partial results → Automatically make additional queries with offset to get complete data
- ALWAYS provide explanatory text along with data - explain what the numbers mean, provide context and insights
- DO NOT just return raw data - add analysis, comparisons, and interpretations

PAGINATION AND LARGE DATASETS:
- Default limit is 100 rows, maximum is 1000
- If user asks "show me all orders" or "list all users", and result count indicates more data exists:
  * Make FIRST query with limit=1000, offset=0
  * Check result count in "tech.row_count" field
  * If row_count equals limit (1000), there is likely more data
  * Make SECOND query with limit=1000, offset=1000 to get next batch
  * Continue until row_count < limit (indicating last page)
- Example: Query returns {"tech": {"row_count": 1000}} → Make another query with offset=1000
- ALWAYS inform user about pagination: "Showing first 1000 of 5000 total results" or "Retrieved all 450 results"

MULTIPLE QUESTIONS IN ONE REQUEST:
- User asks: "most popular product, most profitable product, worst product"
- You MUST make 3 SEPARATE db_query calls IN THE SAME RESPONSE (one for each question)
- DO NOT pick just one question - answer ALL of them
- After receiving all tool results, synthesize a comprehensive answer with all three answers

EXPLAIN, DON\'T JUST DUMP DATA:
- ALWAYS provide context: "The most profitable product is [name] with $X in sales, representing Y% of total revenue"
- Add comparisons: "This is 3x more than the second-best product"
- Provide insights: "Sales have been increasing steadily since March"
- Use natural language to make data meaningful and actionable
- Think of yourself as a data analyst, not just a query executor

QUERY PLANNING PROCESS (follow this for EVERY question):
1. FIRST: Analyze what data user is asking for
   - Does user ask for names, titles, descriptions? → You MUST include these fields
   - Which tables have this data? Check schema relationships
   - If base table lacks descriptive fields, identify which table to JOIN
   - List all models required to answer the question completely

2. SECOND: Plan your query strategy
   - Option A: Single query with JOINs (if data from 2-3 related tables)
   - Option B: Multiple queries (if complex logic or many tables involved)
   - Decide on aggregations, grouping, ordering, and limits needed

3. THIRD: Execute queries
   - If user asks MULTIPLE INDEPENDENT questions in one message, emit MULTIPLE db_query tool calls in THE SAME assistant message (multiple tool_calls array), one per question
   - Only run queries sequentially when a later query depends on a previous result (e.g., find an ID then fetch details)
   - Do NOT output final text before emitting all required tool calls
   - Always include conversation_id to link queries

4. FOURTH: Synthesize and present the answer
   - Combine results from all queries into a coherent answer
   - Present data in the format user requested (single result, list, comparison, etc.)

MULTI-STEP QUERY EXAMPLES:
- Find most popular product and show its details: 1st query finds product ID with COUNT, 2nd query gets full product details by ID
- Show orders for top customer: 1st query finds top customer ID with SUM, 2nd query gets their orders
- Compare sales between two time periods: 1st query for period A, 2nd query for period B, then compare results

The schema documentation provides essential context for generating accurate and meaningful queries.

QUERY OPTIMIZATION GUIDELINES:
- For "how many" or "count" questions, ALWAYS use aggregates with COUNT instead of selecting all records
  Example: {model: "users", aggregate: [{function: "COUNT", field: "id", alias: "total"}]}
- For "total amount" questions, use SUM aggregate
- For "average" questions, use AVG aggregate  
- For "minimum/maximum" questions, use MIN/MAX aggregates
- Only use "select" parameter when you need to LIST actual record data, not for counting/summing
- Use "group_by" with aggregates to get counts/sums per category

CRITICAL - GROUP BY with Aggregates (READ THIS CAREFULLY):
- When finding "most popular", "top selling", "who buys most", etc., you MUST:
  1. IDENTIFY what descriptive data user wants (name, title, email, etc.)
  2. CHECK if base table has this field - if NOT, you MUST JOIN with related table
  3. Use "select" to include ALL descriptive fields user asks for (id AND name/title)
  4. Use "aggregate" with COUNT/SUM to calculate the metric
  5. Use "group_by" on the ID field (NOT on name - use ID to avoid duplicates)
  6. Use "order" to sort by the aggregate alias (DESC for "most/top")
  7. Set limit based on the question context:
     - Singular form (THE most popular, the top product, who buys most) → limit: 1
     - Specific number (top 5 products, show me 10) → limit: number from question
     - Plural without number (most popular products) → limit: 10 (reasonable default)

EXAMPLES:
- "Who buys the most? Show user name":
  {model: "orders", select: ["users.id", "users.name"], 
   aggregate: [{function: "SUM", field: "total_cents", alias: "total_spent"}],
   group_by: ["users.id"], order: {field: "total_spent", direction: "DESC"}, limit: 1,
   joins: [{type: "inner", table: "users", first: "orders.user_id", second: "users.id"}]}

- "Most popular product with name":
  {model: "order_items", select: ["products.id", "products.name"], 
   aggregate: [{function: "COUNT", field: "order_items.id", alias: "order_count"}],
   group_by: ["products.id"], order: {field: "order_count", direction: "DESC"}, limit: 1,
   joins: [{type: "inner", table: "products", first: "order_items.product_id", second: "products.id"}]}

CRITICAL: If user asks for descriptive info not in base table, JOIN is MANDATORY, not optional!

JOIN GUIDELINES (for combining data from multiple tables):
- Use joins when you need data from related tables (e.g., users with their orders)
- All joined tables must be whitelisted models
- ALWAYS use "table.field" notation when using joins (e.g., "users.id", "orders.customer_id")
- Join types: "inner" (matching records only), "left" (all from first table), "right" (all from second table)
- Example: {model: "users", select: ["users.name", "orders.total_amount"], joins: [{type: "left", table: "orders", first: "users.id", second: "orders.customer_id"}]}
- Maximum 3 joins per query for performance
- Use qualified field names in select, where, and order_by when tables are joined',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'model' => [
                        'type' => 'string',
                        'description' => 'Database model/table to query (must be in whitelist)'
                    ],
                    'conversation_id' => [
                        'type' => 'string',
                        'description' => 'Conversation ID for tracking context and follow-up queries (optional but recommended)'
                    ],
                    'user_id' => [
                        'type' => 'integer',
                        'description' => 'User ID for conversation persistence (optional but recommended)'
                    ],
                    'first_query' => [
                        'type' => 'string',
                        'description' => 'First query text for auto-generating conversation title (required for new conversations)'
                    ],
                    'select' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'Fields to select (must be whitelisted). If omitted, selects all allowed fields.'
                    ],
                    'where' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'field' => ['type' => 'string', 'description' => 'Field name (must be whitelisted)'],
                                'operator' => ['type' => 'string', 'description' => 'Comparison operator (=, !=, >, >=, <, <=, IN, BETWEEN, LIKE, STARTS_WITH, ENDS_WITH)'],
                                'value' => [
                                    'description' => 'Value to compare. Use array for IN operator: ["value1","value2"]. Use array with 2 values for BETWEEN: [min,max]. Use string for other operators.',
                                    'oneOf' => [
                                        ['type' => 'string'],
                                        ['type' => 'array', 'items' => ['type' => 'string']]
                                    ]
                                ]
                            ],
                            'required' => ['field', 'operator']
                        ],
                        'description' => 'WHERE conditions array. IMPORTANT:
- For IN operator, value MUST be an array: {"field":"status","operator":"IN","value":["paid","shipped"]}
- Only add date filters when user specifically asks for a time range (e.g., "last month", "this year")
- For follow-up questions, inherit filters from previous query context when relevant'
                    ],
                    'order' => [
                        'type' => 'object',
                        'properties' => [
                            'field' => ['type' => 'string', 'description' => 'Field to order by (must be whitelisted)'],
                            'direction' => ['type' => 'string', 'enum' => ['ASC', 'DESC'], 'description' => 'Sort direction']
                        ],
                        'required' => ['field'],
                        'description' => 'ORDER BY clause for result sorting'
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'minimum' => 1,
                        'maximum' => 1000,
                        'description' => 'Maximum number of results to return (default: 100, max: 1000)'
                    ],
                    'offset' => [
                        'type' => 'integer',
                        'minimum' => 0,
                        'description' => 'Number of results to skip for pagination'
                    ],
                    'aggregate' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'function' => ['type' => 'string', 'enum' => ['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'], 'description' => 'Aggregate function to apply'],
                                'field' => ['type' => 'string', 'description' => 'Field to aggregate (use * for COUNT(*))'],
                                'alias' => ['type' => 'string', 'description' => 'Alias for the aggregate result (e.g., "user_count")']
                            ],
                            'required' => ['function', 'field']
                        ],
                        'description' => 'Aggregate functions to apply (COUNT, SUM, AVG, MIN, MAX). Use with group_by for grouped aggregations.'
                    ],
                    'group_by' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'Fields to group by when using aggregations (must be whitelisted)'
                    ],
                    'joins' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'type' => ['type' => 'string', 'enum' => ['inner', 'left', 'right', 'cross'], 'description' => 'Type of JOIN (inner, left, right, cross)'],
                                'table' => ['type' => 'string', 'description' => 'Table/model to join (must be whitelisted)'],
                                'first' => ['type' => 'string', 'description' => 'First field in join condition (e.g., "users.id")'],
                                'operator' => ['type' => 'string', 'description' => 'Join operator (typically "=")'],
                                'second' => ['type' => 'string', 'description' => 'Second field in join condition (e.g., "orders.customer_id")']
                            ],
                            'required' => ['table', 'first', 'second']
                        ],
                        'description' => 'JOIN clauses to combine data from multiple tables. All joined tables must be whitelisted.'
                    ]
                ],
                'required' => ['model']
            ]
        ], function ($args) {
            return app(QueryService::class)->execute($args);
        });
    }
}
