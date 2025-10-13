# Laravel OpenAI DB Tool

A secure database query tool for Laravel applications that integrates with OpenAI Responses Core package. Enables AI models to safely query databases with enterprise-grade security controls, automatic PII masking, field whitelisting, and comprehensive schema documentation for enhanced AI query generation.

> **🎯 Built for AI**: This package is specifically designed to enable AI models to safely interact with your database while maintaining security, privacy, and data integrity. Includes comprehensive schema documentation system and vector store integration for better AI query generation.

## ✨ Key Features

### 🔒 **Enterprise Security**
- **Field Whitelisting**: Only explicitly allowed fields can be accessed
- **PII Masking**: Automatic masking of sensitive fields (email, phone) with strategy pattern
- **SQL Injection Prevention**: Comprehensive validation with parameterized queries
- **Audit Logging**: Complete request tracing with unique audit IDs
- **Date Filtering**: Optional requirement to prevent full table scans

### 🤖 **AI-First Design**
- **Schema Documentation**: AI-consumable database schema with field descriptions and relationships
- **OpenAI Integration**: Direct export to OpenAI file storage for assistant context
- **Query Examples**: Built-in query patterns and business use cases
- **Contextual Responses**: Human-readable summaries with technical metadata

### 🚀 **Developer Experience**
- **Secure DSL**: Intuitive query syntax with comprehensive validation
- **Unified Response Format**: Consistent structure across all operations
- **Laravel Integration**: Native Laravel service provider with auto-discovery
- **Comprehensive Testing**: Full test coverage for security and functionality

### 📊 **Supported Operations**
- **Operators**: `=`, `!=`, `>`, `>=`, `<`, `<=`, `IN`, `BETWEEN`, `LIKE`, `STARTS_WITH`
- **Query Features**: SELECT, WHERE, ORDER BY, LIMIT, OFFSET, GROUP BY, JOIN with security controls
- **Join Types**: INNER, LEFT, RIGHT, CROSS with field whitelisting
- **Aggregations**: COUNT, SUM, AVG, MIN, MAX with optional GROUP BY
- **Databases**: MySQL 8.0+, PostgreSQL 13+
- **Laravel**: Full compatibility with Laravel 11 and PHP 8.2+

## Installation

```bash
composer require atvardovsky/laravel-openai-db-tool
```

The package will auto-register via Laravel's package discovery.

Publish the configuration file:

```bash
php artisan vendor:publish --provider="Atvardovsky\LaravelOpenAIDBTool\DBToolServiceProvider" --tag="config"
```

## 🔧 Configuration

### **OpenAI API Key**

For schema upload functionality, add your OpenAI API key to `.env`:

```bash
OPENAI_API_KEY=sk-...
```

Or configure in `config/services.php`:

```php
'openai' => [
    'api_key' => env('OPENAI_API_KEY'),
],
```

### **Database Migration**

Run migrations to create required tables:

```bash
php artisan migrate
```

This creates:
- `db_tool_conversations` - Conversation metadata
- `conversation_messages` - Full message history with token optimization
- `db_tool_settings` - Global settings (vector store IDs, etc.)

### **Basic Setup**

Configure your whitelisted models in `config/db_tool.php`:

```php
return [
    'enabled' => env('DB_TOOL_ENABLED', true),
    
    'security' => [
        'require_date_filter' => false,    // Set to true to prevent full table scans
        'max_limit' => 1000,
        'default_limit' => 100,
        'max_date_range_days' => 90,
        'allowed_operators' => ['=', '!=', '>', '>=', '<', '<=', 'IN', 'BETWEEN', 'LIKE', 'STARTS_WITH'],
    ],

    'whitelisted_models' => [
        'users' => [
            // Core database configuration
            'table' => 'users',
            'model' => \App\Models\User::class,
            'date_field' => 'created_at',
            'allowed_fields' => [
                'id', 'name', 'email', 'created_at', 'updated_at', 'status'
            ],
            
            // AI Context & Documentation (RECOMMENDED)
            'description' => 'System users with authentication and profile information',
            'business_purpose' => 'Manages user accounts, authentication, and profile data',
            'field_descriptions' => [
                'id' => 'Unique user identifier (primary key)',
                'name' => 'User\'s full display name',
                'email' => 'User\'s email address for authentication',
                'status' => 'User account status (active, inactive, suspended)',
            ],
            'relationships' => [
                'has_many' => [
                    ['model' => 'orders', 'foreign_key' => 'customer_id']
                ]
            ],
            
            // Security configuration
            'pii_fields' => [
                'email' => 'email',
                'phone' => 'phone'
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

    // Optional: Add custom AI instructions
    'custom_instructions' => env('DB_TOOL_CUSTOM_INSTRUCTIONS', ''),
];
```

### **Custom AI Instructions**

You can add project-specific business rules that appear FIRST in AI system prompts with highest priority:

```env
DB_TOOL_CUSTOM_INSTRUCTIONS="🔴 MANDATORY: All financial queries (revenue/sales/buyer) MUST filter orders: \"where\": [{\"field\": \"status\", \"operator\": \"IN\", \"value\": [\"paid\", \"shipped\"]}]. Only completed orders count toward revenue."
```

**Key Points:**
- Instructions appear **first** before all technical documentation
- Use for business rules, mandatory filters, domain-specific logic
- Supports JSON syntax for specific query requirements
- Example use cases: status filtering, date range requirements, currency rules

### **⚠️ Important Notes**

- **Config Cache Compatible**: Use strategy classes instead of closures for production
- **Security**: Enable `require_date_filter` in production to prevent full table scans
- **AI Context**: Add descriptions and relationships for better AI query generation

## 🤖 AI Integration & Usage

### **Automatic Tool Registration**

The `db.query` tool is automatically registered with OpenAI Responses Core:

```php
use Atvardovsky\LaravelOpenAIResponses\Facades\AIResponses;

// AI can now use database queries in conversations
$response = AIResponses::withTools(['db.query'])->respond([
    ['role' => 'user', 'content' => 'Show me active users from the last 7 days']
]);
```

### **AI-Generated Query Example**

The AI automatically generates secure, contextual queries:

```json
{
    "model": "users",
    "select": ["id", "name", "email", "status", "created_at"],
    "where": [
        {"field": "status", "operator": "=", "value": "active"},
        {"field": "created_at", "operator": ">=", "value": "2024-01-15"}
    ],
    "order": {"field": "created_at", "direction": "DESC"},
    "limit": 50
}
```

### **🔑 Schema-Aware AI Queries**

With schema documentation, AI generates much better queries:

**Before Schema Documentation:**
```json
// Generic query without context
{"model": "users", "select": ["*"], "where": [{"field": "status", "operator": "=", "value": "1"}]}
```

**After Schema Documentation:**
```json
// Contextually appropriate query
{
    "model": "users",
    "select": ["id", "name", "email", "status", "created_at"],
    "where": [
        {"field": "status", "operator": "=", "value": "active"},
        {"field": "created_at", "operator": ">=", "value": "2024-01-01"}
    ],
    "order": {"field": "created_at", "direction": "DESC"}
}
```

### Direct Usage

You can also use the QueryService directly:

```php
use Atvardovsky\LaravelOpenAIDBTool\QueryService;

$queryService = app(QueryService::class);

$result = $queryService->execute([
    'model' => 'users',
    'select' => ['id', 'name', 'email'],
    'where' => [
        ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01'],
        ['field' => 'status', 'operator' => '=', 'value' => 'active']
    ],
    'order' => ['field' => 'created_at', 'direction' => 'DESC'],
    'limit' => 100
]);
```

## Response Format

All queries return a unified response structure:

```php
[
    'answer' => 'Found 25 records in users where status = active and created_at >= 2024-01-01, ordered by created_at DESC.',
    'data_preview' => [
        ['id' => 1, 'name' => 'John Doe', 'email' => 'jo***@example.com'],
        // ... up to 10 preview rows
    ],
    'highlights' => [
        ['field' => 'status', 'condition' => '=', 'value' => 'active'],
        ['field' => 'created_at', 'condition' => '>=', 'value' => '2024-01-01']
    ],
    'context' => 'Query executed on users table selecting fields: id, name, email',
    'annotations' => [
        ['type' => 'pii_masking', 'message' => 'PII fields have been masked for privacy protection', 'fields' => ['email']],
        ['type' => 'security', 'message' => 'Query executed with field whitelisting and security controls']
    ],
    'warnings' => [
        ['type' => 'result_truncated', 'message' => 'Results may be truncated due to limit. Consider adjusting your query.']
    ],
    'tech' => [
        'row_count' => 25,
        'truncated' => true,
        'exec_ms' => 42.5,
        'audit_id' => 'f47ac10b-58cc-4372-a567-0e02b2c3d479',
        'schema_version' => '1.0'
    ]
]
```

## Security Features

### Optional Security Controls

When enabled in configuration, the following security control is enforced:

- **Date Filter** (`require_date_filter`): Requires date field condition to prevent full table scans

### Field Whitelisting

Only explicitly allowed fields can be selected or used in WHERE conditions.

### Operator Restrictions

Only safe operators are allowed: `=`, `!=`, `>`, `>=`, `<`, `<=`, `IN`, `BETWEEN`, `LIKE`, `STARTS_WITH`

### PII Masking

Sensitive fields are automatically masked:

```php
// Email masking
'john.doe@example.com' → 'jo***@example.com'

// Phone masking  
'+1234567890' → '******7890'
```

### Audit Logging

All queries are logged with unique audit IDs for compliance and debugging.

## DSL Reference

### Basic Query Structure

```php
[
    'model' => 'users',           // Required: whitelisted model name
    'select' => ['id', 'name'],   // Optional: fields to select (default: all allowed)
    'where' => [...],             // Optional (date filter required if require_date_filter is enabled)
    'order' => [...],             // Optional: ORDER BY clause
    'limit' => 100,               // Optional: LIMIT (max 1000)
    'offset' => 50                // Optional: OFFSET
]
```

### WHERE Conditions

```php
'where' => [
    ['field' => 'status', 'operator' => '=', 'value' => 'active'],
    ['field' => 'created_at', 'operator' => '>=', 'value' => '2024-01-01'],
    ['field' => 'category', 'operator' => 'IN', 'value' => ['tech', 'business']],
    ['field' => 'price', 'operator' => 'BETWEEN', 'value' => [10, 100]],
    ['field' => 'title', 'operator' => 'LIKE', 'value' => 'search term'],
    ['field' => 'description', 'operator' => 'STARTS_WITH', 'value' => 'prefix']
]
```

### ORDER BY

```php
'order' => [
    'field' => 'created_at',
    'direction' => 'DESC'  // ASC or DESC
]
```

### JOIN Clauses

```php
'joins' => [
    [
        'type' => 'inner',  // inner, left, right, cross
        'table' => 'orders',
        'first' => 'users.id',
        'operator' => '=',
        'second' => 'orders.customer_id'
    ]
]

// Example: Users with their orders
[
    'model' => 'users',
    'select' => ['users.id', 'users.name', 'orders.order_number', 'orders.total_amount'],
    'joins' => [
        [
            'type' => 'left',
            'table' => 'orders',
            'first' => 'users.id',
            'second' => 'orders.customer_id'
        ]
    ],
    'where' => [
        ['field' => 'users.created_at', 'operator' => '>=', 'value' => '2024-01-01']
    ]
]
```

**JOIN Security:**
- All joined tables must be whitelisted models
- Join fields must be in allowed_fields for respective models
- Fields must use `table.field` notation
- Maximum of 3 joins per query (configurable)

## 🗂️ Vector Store Integration

Create OpenAI vector stores with your database schema for AI-powered query generation:

```bash
# Export schema and create vector store automatically
php artisan db-tool:export-schema --format=json --upload
```

The command will:
1. **Delete old schema files** from OpenAI (if they exist)
2. Generate comprehensive schema documentation (JSON format)
3. Upload the schema file to OpenAI File Storage
4. Create a vector store with the uploaded file
5. **Store vector store ID globally** in the database for all conversations
6. Display the Vector Store ID and file ID

**Automatic Schema Access:**

The vector store is **globally shared** across all conversations:
- Schema IDs are stored persistently in the `db_tool_settings` table
- The `file_search` tool is automatically enabled when a vector store exists
- AI can query schema documentation before generating database queries
- Old schema files are automatically deleted when uploading new versions

**No manual setup required!** Just run the export command and the AI will automatically have access to your database schema documentation via the `file_search` tool.

For programmatic vector store creation, use the base package's `VectorStoreService`:

```php
use Atvardovsky\LaravelOpenAIResponses\Services\VectorStoreService;

$vectorStoreService = app(VectorStoreService::class);
$result = $vectorStoreService->createFromSchema($schemaContent, 'My Database Schema');

// Returns: ['vector_store_id' => 'vs_...', 'file_id' => 'file_...', 'status' => 'created']
```

## Testing

Run the test suite:

```bash
composer test
```

The package includes comprehensive tests for:

- ✅ Basic query execution
- ✅ Field selection and validation
- ✅ PII masking functionality
- ✅ All supported operators
- ✅ Order by and pagination
- ✅ Security validations
- ✅ Error handling
- ✅ Response structure validation
- ✅ Query validation and security
- ✅ MySQL and PostgreSQL compatibility

## 📚 Schema Documentation System

### **🎯 The Problem This Solves**

Without context, AI models generate generic database queries because they don't understand:
- What each table represents (users, orders, products, etc.)
- What each field means (is `status` an order status or user status?)
- How tables relate to each other
- What queries make business sense
- Which fields contain sensitive data

### **✨ The Solution**

Our schema documentation system provides AI models with comprehensive database context through:
- **Business descriptions** for each model and field
- **Relationship mappings** between tables
- **Query examples** and common patterns
- **PII identification** and sensitivity levels
- **Export to OpenAI file storage** for assistant context

### Quick Start

1. **Configure your models** with descriptions in `config/db_tool.php`:

```php
'whitelisted_models' => [
    'users' => [
        'table' => 'users',
        'description' => 'System users with authentication and profile information',
        'business_purpose' => 'Manages user accounts, authentication, and profile data',
        'field_descriptions' => [
            'id' => 'Unique user identifier (primary key)',
            'name' => 'User\'s full display name',
            'email' => 'User\'s email address for authentication',
            'status' => 'User account status (active, inactive, suspended)',
        ],
        'relationships' => [
            'has_many' => [
                ['model' => 'orders', 'foreign_key' => 'customer_id']
            ]
        ],
        'typical_queries' => [
            'Get active users for reporting',
            'Find users by role for permissions management'
        ]
        // ... other configuration
    ]
]
```

2. **Export schema documentation**:

```bash
# Generate JSON schema documentation
php artisan db-tool:export-schema --format=json

# Generate and create OpenAI vector store (requires OPENAI_API_KEY in .env)
php artisan db-tool:export-schema --format=json --upload

# Generate human-readable Markdown
php artisan db-tool:export-schema --format=markdown
```

3. **Use with OpenAI Assistant**:
   - The `--upload` flag automatically creates a vector store with your schema
   - Copy the Vector Store ID from the command output
   - Add the `file_search` tool to your OpenAI assistant
   - Attach the vector store ID to your assistant
   - AI can now search your database schema documentation!

### Benefits

**Before Schema Documentation:**
```json
// Generic, unclear query
{
  "model": "users",
  "select": ["*"],
  "where": [{"field": "status", "operator": "=", "value": "1"}]
}
```

**After Schema Documentation:**
```json
// Informed, business-meaningful query
{
  "model": "users",
  "select": ["id", "name", "email", "status", "created_at"],
  "where": [
    {"field": "status", "operator": "=", "value": "active"},
    {"field": "created_at", "operator": ">=", "value": "2024-01-01"}
  ],
  "order": {"field": "created_at", "direction": "DESC"},
  "limit": 50
}
```

### Documentation

For complete schema documentation setup and usage, see:
- [`docs/SCHEMA_DOCUMENTATION.md`](docs/SCHEMA_DOCUMENTATION.md) - Comprehensive setup guide
- [`docs/API_DOCUMENTATION.md`](docs/API_DOCUMENTATION.md) - API documentation generation

## 💬 **Context & Conversation Management**

### **🧠 Smart Context Usage**

The package is designed to work efficiently within AI context limits:

```json
// Returns compact, context-efficient responses
{
  "answer": "Found 10,247 users (showing top 10)",      // Summary, not raw data
  "data_preview": [/* 10 samples, not 10,247 rows */], // Samples only
  "tech": {"row_count": 10247, "truncated": true}      // Metadata for AI awareness
}
```

### **🔄 Multi-Turn Conversations**

AI can build complex analysis through multiple focused queries:

```
Turn 1: "How many customers do we have?" 
→ Quick count query (minimal context)

Turn 2: "Show me the top 10 by revenue"
→ Focused query with specific data

Turn 3: "Get order history for customer #123"  
→ Targeted query using previous results
```

### **📊 Context Optimization Benefits**

| Strategy | Token Savings | Capability |
|----------|---------------|------------|
| **Result Limiting** | 90% reduction | Sample data with full awareness |
| **Progressive Queries** | 80% reduction | Build complex analysis incrementally |
| **Smart Summaries** | 95% reduction | Key insights without raw data |
| **Schema On-Demand** | 85% reduction | Load only needed schema sections |

### **🎯 Example: Efficient Customer Analysis**

**Traditional Approach (Context Overflow):**
```json
// Single massive query
{"select": ["*"], "limit": 10000}  // 100K+ tokens!
```

**Optimized Approach (Context Efficient):**
```
Query 1: Customer count and segments    →  2K tokens
Query 2: Top 10 customers by revenue   →  1K tokens  
Query 3: Orders for top customer       →  1.5K tokens
Total: 4.5K tokens (96% reduction!)
```

### **♻️ Memory Management**

Configure conversation persistence and cleanup:

```env
# Conversation memory settings
DB_TOOL_CONVERSATION_TTL=172800           # 2 days (0 = infinite)
DB_TOOL_MAX_CONVERSATION_LENGTH=50        # Keep last 50 query summaries
DB_TOOL_QUERY_RESULTS_TTL=3600            # 1 hour cache (0 = infinite)
DB_TOOL_AUTO_CLEANUP=true                 # Automatic cleanup enabled
```

**Memory cleanup commands:**
```bash
php artisan db-tool:cleanup-memory --stats    # Show usage stats
php artisan db-tool:cleanup-memory --dry-run  # Preview cleanup
php artisan db-tool:cleanup-memory            # Run cleanup
```

For detailed context optimization strategies, see [`docs/CONVERSATION_MANAGEMENT.md`](docs/CONVERSATION_MANAGEMENT.md).

## Error Handling

When queries fail validation or execution, the tool returns a structured error response:

```php
[
    'answer' => 'Query failed: Field \'invalid_field\' is not allowed for model \'users\'',
    'data_preview' => [],
    'warnings' => [
        ['type' => 'execution_failed', 'message' => 'Field validation error']
    ],
    'tech' => [
        'row_count' => 0,
        'exec_ms' => 1.2,
        'audit_id' => '...'
    ]
]
```

## 🤖 For AI Coding Agents

### **Quick Context**
This is a **security-first database query tool** for AI models. Key architectural decisions:

- **Security Pattern**: Defense in depth with field whitelisting, PII masking, query validation
- **Response Format**: Unified structure with answer, data_preview, highlights, context, annotations, warnings, tech
- **Configuration**: Strategy pattern for PII masking (config:cache compatible)
- **Testing**: Comprehensive security and functionality tests in `tests/`

### **Development Guidelines**
- **Always validate** against whitelists (models, fields, operators)
- **Field whitelisting** is mandatory for all queries
- **PII considerations** in all output (results, text, logs)
- **Audit logging** with unique IDs for all operations
- **Error handling** with structured responses

### **Key Files for AI Agents**
- [`AGENTS.md`](AGENTS.md) - Complete development guide for AI agents
- [`docs/IMPROVEMENTS.md`](docs/IMPROVEMENTS.md) - Recent security improvements
- [`docs/SCHEMA_DOCUMENTATION.md`](docs/SCHEMA_DOCUMENTATION.md) - Schema system guide
- [`docs/CONVERSATION_MANAGEMENT.md`](docs/CONVERSATION_MANAGEMENT.md) - Context optimization strategies
- [`docs/MEMORY_MANAGEMENT.md`](docs/MEMORY_MANAGEMENT.md) - Memory aging and cleanup configuration
- [`src/QueryService.php`](src/QueryService.php) - Core query engine with security
- [`config/db_tool.php`](config/db_tool.php) - Configuration with AI context

### **Testing & Validation**
```bash
composer test                    # Run full test suite
php artisan test                # Laravel test runner  
php artisan config:cache        # Verify config cache compatibility
php artisan db-tool:export-schema --format=json  # Generate schema docs
```

## 📋 Requirements

- **PHP**: 8.2+ with `declare(strict_types=1)` throughout
- **Laravel**: 11.0+ with full service provider integration
- **Dependencies**: Laravel OpenAI Responses Core package
- **Databases**: MySQL 8.0+ or PostgreSQL 13+
- **Security**: Production-ready with config caching support

## Contributing

1. Fork the repository
2. Create a feature branch
3. Add tests for new functionality
4. Run the test suite: `composer test`
5. Submit a pull request

## License

MIT License. See [LICENSE](LICENSE) for details.

## 🔒 Security

This package implements **defense-in-depth security** with multiple layers of protection:

- **Field Whitelisting**: Only explicitly allowed fields can be accessed
- **Input Validation**: Comprehensive parameter validation and sanitization
- **PII Protection**: Automatic masking with configurable strategies
- **SQL Injection Prevention**: Parameterized queries and operator validation
- **Audit Logging**: Complete request tracing for compliance
- **Resource Protection**: Limits on query size, complexity, and execution time
- **Optional Date Filtering**: Configurable requirement to prevent full table scans

**Reporting Security Issues**: If you discover any security vulnerabilities, please email security@example.com instead of using the issue tracker.

---

## 📊 Package Status

- ✅ **Production Ready**: Config-cache compatible, strict typing, comprehensive security
- ✅ **AI Optimized**: Schema documentation system for enhanced AI query generation  
- ✅ **Well Tested**: Comprehensive test suite covering security and functionality
- ✅ **Documented**: Complete API documentation and setup guides
- ✅ **Maintained**: Active development with security-first approach

**Perfect for**: AI-powered applications requiring secure database access with comprehensive audit trails and PII protection.
