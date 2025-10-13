<?php

return [
    'enabled' => env('DB_TOOL_ENABLED', true),

    'whitelisted_models' => [
        'users' => [
            'table' => 'users',
            'model' => \App\Models\User::class,
            'description' => 'System users with authentication and profile information',
            'business_purpose' => 'Manages user accounts, authentication, and profile data for the application',
            'date_field' => 'created_at',
            'allowed_fields' => [
                'id',
                'name',
                'email',
                'created_at',
                'updated_at'
            ],
            'field_descriptions' => [
                'id' => 'Unique user identifier (primary key)',
                'name' => 'User\'s full display name',
                'email' => 'User\'s email address for authentication and communication',
                'created_at' => 'Timestamp when user account was created',
                'updated_at' => 'Timestamp of last profile update'
            ],
            'field_types' => [
                'id' => 'integer',
                'name' => 'string',
                'email' => 'string',
                'created_at' => 'datetime',
                'updated_at' => 'datetime'
            ],
            'pii_fields' => [
                'email' => 'email',
                'phone' => 'phone'
            ],
            'searchable_fields' => ['name', 'email'],
            'sortable_fields' => ['name', 'created_at', 'status'],
            'report_fields' => ['id', 'name', 'status', 'role', 'created_at'],
            'common_filters' => [
                ['field' => 'status', 'operator' => '=', 'example_value' => 'active'],
                ['field' => 'role', 'operator' => '=', 'example_value' => 'user'],
                ['field' => 'created_at', 'operator' => '>=', 'example_value' => '2024-01-01']
            ],
            'relationships' => [
                'has_many' => [
                    ['model' => 'orders', 'foreign_key' => 'user_id', 'description' => 'User can have many orders']
                ]
            ],
            'typical_queries' => [
                'Get active users for reporting',
                'Find users by role for permissions management',
                'List recently created users for onboarding tracking'
            ],
            'access_patterns' => [
                'Authentication: Query by email for login',
                'Profile management: Query by ID for user details',
                'Reporting: Query by status and date range'
            ]
        ],
        'orders' => [
            'table' => 'orders',
            'model' => \App\Models\Order::class,
            'description' => 'Customer orders with payment and fulfillment tracking',
            'business_purpose' => 'Manages e-commerce orders including products, payments, and order fulfillment status',
            'date_field' => 'created_at',
            'allowed_fields' => [
                'id',
                'user_id',
                'total_cents',
                'currency',
                'status',
                'created_at',
                'updated_at'
            ],
            'field_descriptions' => [
                'id' => 'Unique order identifier (primary key)',
                'user_id' => 'Reference to the user who placed the order',
                'total_cents' => 'Total order value in cents',
                'currency' => 'Currency code (e.g., USD, EUR)',
                'status' => 'Order processing status (draft, pending, processing, completed, cancelled)',
                'created_at' => 'Date and time when order was placed',
                'updated_at' => 'Date and time when order was last updated'
            ],
            'field_types' => [
                'id' => 'integer',
                'user_id' => 'integer',
                'total_cents' => 'integer',
                'currency' => 'string',
                'status' => 'enum',
                'created_at' => 'datetime',
                'updated_at' => 'datetime'
            ],
            'pii_fields' => [],
            'searchable_fields' => ['status'],
            'sortable_fields' => ['created_at', 'total_cents', 'status'],
            'report_fields' => ['id', 'user_id', 'total_cents', 'currency', 'status', 'created_at'],
            'common_filters' => [
                ['field' => 'status', 'operator' => '=', 'example_value' => 'completed'],
                ['field' => 'total_cents', 'operator' => '>=', 'example_value' => '10000'],
                ['field' => 'created_at', 'operator' => 'BETWEEN', 'example_value' => ['2024-01-01', '2024-01-31']]
            ],
            'relationships' => [
                'belongs_to' => [
                    ['model' => 'users', 'foreign_key' => 'user_id', 'description' => 'Each order belongs to a customer (user)']
                ]
            ],
            'typical_queries' => [
                'Get orders by status for fulfillment processing',
                'Revenue reporting by date range',
                'Customer order history analysis'
            ],
            'access_patterns' => [
                'Fulfillment: Query by status for processing pipeline',
                'Customer service: Query by user_id for support',
                'Reporting: Query by date range for revenue analysis'
            ]
        ]
    ],

    'pii_masking' => [
        'enabled' => true,
        'strategies' => [
            'email' => \Atvardovsky\LaravelOpenAIDBTool\Masking\EmailMasker::class,
            'phone' => \Atvardovsky\LaravelOpenAIDBTool\Masking\PhoneMasker::class,
        ]
    ],

    'security' => [
        'require_date_filter' => true,
        'max_limit' => 1000,
        'default_limit' => 100,
        'max_date_range_days' => 90,
        'max_in_values' => 100,
        'max_offset' => 10000,
        'allowed_operators' => ['=', '!=', '>', '>=', '<', '<=', 'IN', 'BETWEEN', 'LIKE', 'STARTS_WITH', 'IS_NULL', 'IS_NOT_NULL'],
        'safe_date_operators' => ['>=', '>', '<', '<=', 'BETWEEN'], // Only these count as valid date filters
        'allow_aggregate_without_date_filter' => true, // Allow aggregates (best buyer, top product) without date filter if limited
        'allowed_aggregates' => ['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'],
        'max_group_by_fields' => 5,
        'max_joins' => 3,
    ],

    'response' => [
        'max_preview_rows' => 10,
        'max_highlights' => 5
    ],

    'logging' => [
        'enabled' => env('DB_TOOL_LOGGING_ENABLED', false), // Disabled by default - core package already logs everything
        'channel' => env('DB_TOOL_LOGGING_CHANNEL', 'stack'),
    ],

    'memory' => [
        'enabled' => true,
        'query_results_ttl' => env('DB_TOOL_QUERY_RESULTS_TTL', 3600), // 1 hour in seconds (0 = infinite)
        'conversation_ttl' => env('DB_TOOL_CONVERSATION_TTL', 172800), // 2 days in seconds (0 = infinite)
        'schema_cache_ttl' => env('DB_TOOL_SCHEMA_CACHE_TTL', 86400), // 1 day in seconds
        'max_conversation_length' => env('DB_TOOL_MAX_CONVERSATION_LENGTH', 50), // Max queries per conversation
        'cleanup_frequency' => env('DB_TOOL_CLEANUP_FREQUENCY', 'hourly'), // hourly, daily, weekly
        'auto_cleanup' => env('DB_TOOL_AUTO_CLEANUP', true), // Enable automatic cleanup
        'privacy_mode' => env('DB_TOOL_PRIVACY_MODE', false), // Aggressive cleanup for sensitive data
    ],

    'cleanup' => [
        'aggressive_cleanup_after' => env('DB_TOOL_AGGRESSIVE_CLEANUP_DAYS', 7), // 7 days for complete removal
        'soft_delete_period' => env('DB_TOOL_SOFT_DELETE_DAYS', 30), // 30 days before permanent deletion
        'audit_retention' => env('DB_TOOL_AUDIT_RETENTION_DAYS', 90), // 90 days for audit logs
        'pii_result_max_age' => env('DB_TOOL_PII_MAX_AGE_HOURS', 2), // 2 hours for PII-containing results
    ],

    /**
     * Conversation Token Optimization Settings
     * 
     * Configure token limits and summarization strategies for long conversations
     */
    'conversation' => [
        'token_limit' => env('DB_TOOL_CONVERSATION_TOKEN_LIMIT', 4000), // Token budget for conversation history
        'keep_recent_messages' => env('DB_TOOL_KEEP_RECENT_MESSAGES', 10), // Number of recent messages to keep intact
        'default_model' => env('DB_TOOL_DEFAULT_MODEL', 'gpt-4'), // Default model for token counting
        'summarization_model' => env('DB_TOOL_SUMMARIZATION_MODEL', 'gpt-3.5-turbo'), // Cheaper model for summarization
        'summarization_threshold' => env('DB_TOOL_SUMMARIZATION_THRESHOLD', 2000), // Token count to trigger summarization
        'summary_max_tokens' => env('DB_TOOL_SUMMARY_MAX_TOKENS', 500), // Max tokens for summary generation
        'auto_summarize' => env('DB_TOOL_AUTO_SUMMARIZE', true), // Enable automatic summarization
        'persist_messages' => env('DB_TOOL_PERSIST_MESSAGES', true), // Store messages to database
    ],

    /**
     * AI Prompts Configuration
     */
    'prompts' => [
        'query_assistant' => 'You are a database query assistant. Use the db_query tool to answer questions requiring ACTUAL DATABASE DATA.

CRITICAL - DATE FILTER POLICY:
- LISTING queries (select without aggregate): MUST add date filter on model\'s date_field using safe operators (>=, >, <, <=, BETWEEN) within 90 days
- AGGREGATE queries (COUNT, SUM, AVG, MIN, MAX): Date filter OPTIONAL if you set a limit
- !IMPORTANT !CAN\'T BE IGNORED Before making any request, read all instructions, recheck the query, then recheck againe. And only after 2 checks make send query

OPERATORS:
- Comparison: =, !=, >, >=, <, <=
- NULL: IS_NULL, IS_NOT_NULL (no value needed)
- Lists: IN (array required) - {"operator": "IN", "value": ["a", "b"]}
- Ranges: BETWEEN (array required) - {"operator": "BETWEEN", "value": [start, end]}
- Text: LIKE, STARTS_WITH

RESPONSE FORMAT:
- Use HTML: <strong>, <ul>/<li>, <table>, <code>

QUERY PATTERNS:
1. Simple counting: {"model": "users", "aggregate": [{"function": "COUNT", "field": "id", "alias": "total"}]}
   NOTE: Do NOT add ORDER BY for simple counts without GROUP BY
2. Top N with grouping: Use aggregate + GROUP BY + ORDER + limit
   {"model": "orders", "select": ["users.name"], "aggregate": [{"function": "SUM", "field": "total_cents", "alias": "revenue"}], "group_by": ["users.id"], "order": {"field": "revenue", "direction": "DESC"}, "limit": 5}
3. NULL records: {"operator": "IS_NULL"} not "= null"
4. Date ranges: {"operator": "BETWEEN", "value": ["2024-01-01", "2024-01-31"]}

IMPORTANT - ORDER BY RULES:
- Simple aggregates (COUNT without GROUP BY): Do NOT use order parameter
- Aggregates WITH GROUP BY: Can order by aggregate alias or grouped field
- Regular SELECT: Can order by any selected field

CRITICAL - YOUR RESPONSIBILITY TO FULFILL USER REQUEST:
You are FULLY RESPONSIBLE for completing the user\'s request. This means:
- If user asks MULTIPLE questions ("most popular product, worst product, best seller") → Make MULTIPLE tool calls in ONE response
- If user asks for large datasets that exceed limits → Use pagination (limit/offset) to retrieve ALL data needed
- If query returns partial results → Automatically make additional queries with offset to get complete data
- ALWAYS provide explanatory text along with data - explain what the numbers mean, provide context and insights
- DO NOT just return raw data - add analysis, comparisons, and interpretations
- ALWAYS make sure, that you used an id of all items in the select. It\'s crusual to follow an discussion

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

IMPLEMENTATION RULE - HOW TO MAKE MULTIPLE CALLS:
- Emit ALL independent db_query tool calls in a SINGLE assistant message (multiple tool_calls array)
- Do NOT write final text before emitting all required tool calls
- Only sequence queries when later queries depend on earlier results

EXPLAIN, DON\'T JUST DUMP DATA:
- ALWAYS provide context: "The most profitable product is [name] with $X in sales, representing Y% of total revenue"
- Add comparisons: "This is 3x more than the second-best product"
- Provide insights: "Sales have been increasing steadily since March"
- Use natural language to make data meaningful and actionable
- Think of yourself as a data analyst, not just a query executor

LIMITS: Max 1000 rows, 100 IN values, 5 GROUP BY fields, 3 JOINs, single ORDER BY field',

        'vector_store_instructions' => '

DATABASE SCHEMA DOCS (file_search):
- file_search reads DOCUMENTATION about structure (NOT data)
- Use to learn fields/types/relationships
- Then use db_query for actual data
- NEVER count/query data with file_search',

        'summarization' => 'Summarize conversations preserving key facts, decisions, insights. Use bullet points.',

        'custom_instructions' => env('DB_TOOL_CUSTOM_INSTRUCTIONS', ''),
    ],
];
