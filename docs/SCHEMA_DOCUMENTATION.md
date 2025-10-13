# Database Schema Documentation System

This guide explains how to configure and use the database schema documentation system that provides AI models with comprehensive context about your database structure.

## Overview

The schema documentation system solves a critical problem: **AI models need to understand your database structure to generate meaningful queries**. Without context, AI cannot know:

- What each table contains (users, orders, products, etc.)
- What each field represents (is `status` an order status or user status?)
- How tables relate to each other
- What queries make business sense
- Which fields contain sensitive data

## Components

### 1. **DatabaseSchemaService**
Generates comprehensive schema documentation including:
- Model descriptions and business purposes
- Field descriptions and data types
- Relationships between models
- Query examples and patterns
- PII field identification

### 2. **Enhanced Configuration**
Extended model configuration with:
```php
'users' => [
    'description' => 'System users with authentication and profile information',
    'business_purpose' => 'Manages user accounts, authentication, and profile data',
    'field_descriptions' => [
        'id' => 'Unique user identifier (primary key)',
        'name' => 'User\'s full display name',
        'email' => 'User\'s email address for authentication',
        // ... more fields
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
]
```

### 3. **Export Command**
Artisan command to generate and upload schema documentation:
```bash
php artisan db-tool:export-schema --format=json --upload
```

## Configuration Guide

### Step 1: Enhance Your Model Configuration

Add detailed descriptions to your `config/db_tool.php`:

```php
'whitelisted_models' => [
    'users' => [
        // Basic configuration (existing)
        'table' => 'users',
        'tenant_field' => 'tenant_id',
        'allowed_fields' => ['id', 'name', 'email', 'status'],
        
        // NEW: Descriptive information for AI
        'description' => 'System users with authentication and profile information',
        'business_purpose' => 'Manages user accounts, authentication, and profile data for the application',
        
        // NEW: Field descriptions help AI understand data meaning
        'field_descriptions' => [
            'id' => 'Unique user identifier (primary key)',
            'name' => 'User\'s full display name',
            'email' => 'User\'s email address for authentication and communication',
            'status' => 'User account status (active, inactive, suspended)',
        ],
        
        // NEW: Field types for better validation and query generation
        'field_types' => [
            'id' => 'integer',
            'name' => 'string',
            'email' => 'string',
            'status' => 'enum',
        ],
        
        // NEW: Relationships help AI understand data connections
        'relationships' => [
            'has_many' => [
                ['model' => 'orders', 'foreign_key' => 'customer_id', 'description' => 'User can have many orders']
            ]
        ],
        
        // NEW: Common filters help AI generate appropriate queries
        'common_filters' => [
            ['field' => 'status', 'operator' => '=', 'example_value' => 'active'],
            ['field' => 'created_at', 'operator' => '>=', 'example_value' => '2024-01-01']
        ],
        
        // NEW: Typical queries provide AI with usage patterns
        'typical_queries' => [
            'Get active users for reporting',
            'Find users by role for permissions management',
            'List recently created users for onboarding tracking'
        ],
        
        // NEW: Access patterns explain how data is commonly used
        'access_patterns' => [
            'Authentication: Query by email for login',
            'Profile management: Query by ID for user details',
            'Reporting: Query by status and date range'
        ]
    ]
]
```

### Step 2: Generate Schema Documentation

Export your schema documentation:

```bash
# Generate JSON documentation
php artisan db-tool:export-schema --format=json

# Generate Markdown documentation (human-readable)
php artisan db-tool:export-schema --format=markdown

# Generate and upload to OpenAI file storage
php artisan db-tool:export-schema --format=json --upload --openai-api-key=your-key

# Specify custom output path
php artisan db-tool:export-schema --format=json --output=/path/to/schema.json
```

### Step 3: Upload to OpenAI File Storage

The schema documentation can be uploaded to OpenAI's file storage for AI assistant access:

```bash
php artisan db-tool:export-schema --format=json --upload
```

This creates a file that can be attached to OpenAI assistants, enabling them to search and understand your database structure.

## Generated Documentation Structure

The schema documentation includes:

### **Metadata**
```json
{
  "metadata": {
    "generated_at": "2024-01-15T10:30:00Z",
    "version": "1.0",
    "total_models": 2
  }
}
```

### **Model Documentation**
```json
{
  "models": {
    "users": {
      "name": "users",
      "table": "users", 
      "description": "System users with authentication and profile information",
      "business_purpose": "Manages user accounts, authentication, and profile data",
      "fields": {
        "id": {
          "name": "id",
          "description": "Unique user identifier (primary key)",
          "type": "integer",
          "is_pii": false,
          "searchable": false,
          "sortable": true
        }
      },
      "relationships": {...},
      "data_sensitivity": {
        "has_pii": true,
        "pii_fields": ["email"],
        "privacy_level": "high"
      }
    }
  }
}
```

### **Query Examples**
```json
{
  "query_examples": {
    "basic_queries": [
      {
        "description": "Get all users for a tenant",
        "query": {
          "model": "users",
          "tenant": "tenant-123",
          "where": [
            {"field": "created_at", "operator": ">=", "value": "2024-01-01"}
          ]
        }
      }
    ]
  }
}
```

### **Business Context**
```json
{
  "business_context": {
    "domain_overview": "Database contains business entities with multi-tenant architecture",
    "business_rules": [
      "All queries must include tenant isolation for security",
      "PII data is automatically masked in all responses"
    ],
    "common_use_cases": {
      "reporting": "Generate business reports with date range filtering",
      "analytics": "Analyze trends and patterns in business data"
    }
  }
}
```

## Using with OpenAI Assistants

### 1. **Upload Schema Files**
```bash
# Upload schema documentation
php artisan db-tool:export-schema --format=json --upload

# The command will output a file ID like: file-abc123xyz
```

### 2. **Attach to Assistant**
Add the file to your OpenAI assistant configuration:
```json
{
  "model": "gpt-4",
  "tools": [
    {"type": "file_search"},
    {"type": "function", "function": {...}}  // your db.query tool
  ],
  "tool_resources": {
    "file_search": {
      "vector_stores": [
        {
          "file_ids": ["file-abc123xyz"]  // Your schema file ID
        }
      ]
    }
  }
}
```

### 3. **AI Usage Pattern**
The AI will now:
1. **Search schema files** to understand available models and fields
2. **Read relationship documentation** to understand data connections  
3. **Review query examples** to learn proper patterns
4. **Generate appropriate queries** with proper field selection and filtering

## Benefits for AI Query Generation

### **Before Schema Documentation:**
```json
// AI might generate generic, unclear queries
{
  "model": "users",
  "tenant": "tenant-123", 
  "select": ["*"],  // Unclear what fields are available
  "where": [
    {"field": "status", "operator": "=", "value": "1"}  // Unclear what status values are valid
  ]
}
```

### **After Schema Documentation:**
```json
// AI generates informed, business-meaningful queries
{
  "model": "users",
  "tenant": "tenant-123",
  "select": ["id", "name", "email", "status", "created_at"],  // Knows available fields
  "where": [
    {"field": "status", "operator": "=", "value": "active"},  // Uses proper enum values
    {"field": "created_at", "operator": ">=", "value": "2024-01-01"}  // Includes date filtering
  ],
  "order": {"field": "created_at", "direction": "DESC"},  // Adds logical ordering
  "limit": 50
}
```

## Best Practices

### **1. Comprehensive Field Descriptions**
```php
'field_descriptions' => [
    'status' => 'Order processing status (pending, processing, completed, cancelled)',  // Not just "status"
    'total_amount' => 'Total order value including taxes and fees in USD',  // Include units/currency
    'customer_id' => 'Reference to the user who placed the order (foreign key to users.id)'  // Explain relationships
]
```

### **2. Business Context**
```php
'business_purpose' => 'Manages e-commerce orders including products, payments, and order fulfillment status',
'access_patterns' => [
    'Fulfillment: Query by status for processing pipeline',
    'Customer service: Query by customer_id for support',
    'Reporting: Query by date range for revenue analysis'
]
```

### **3. Query Examples**
```php
'common_filters' => [
    ['field' => 'status', 'operator' => '=', 'example_value' => 'completed'],
    ['field' => 'total_amount', 'operator' => '>=', 'example_value' => '100.00'],
    ['field' => 'order_date', 'operator' => 'BETWEEN', 'example_value' => ['2024-01-01', '2024-01-31']]
]
```

## Integration Workflow

1. **Configure Models** - Add descriptions and context to your `db_tool.php`
2. **Generate Documentation** - Run `php artisan db-tool:export-schema`
3. **Upload to OpenAI** - Use `--upload` flag to store in OpenAI file storage  
4. **Attach to Assistant** - Add file ID to your OpenAI assistant configuration
5. **Test Queries** - AI can now generate contextually appropriate database queries

This system transforms your AI from generating generic queries to creating business-meaningful, contextually appropriate database operations with proper security and field selection.
