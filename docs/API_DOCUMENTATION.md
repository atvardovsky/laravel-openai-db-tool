# API Documentation Guide

This document explains how to generate comprehensive API documentation from the phpDoc comments in the Laravel OpenAI DB Tool package using `laravel-apidoc-generator`.

## Overview

The package includes extensive phpDoc comments compatible with `laravel-apidoc-generator` (also known as Scribe) to automatically generate professional API documentation.

## Installation

First, install the Laravel API Documentation Generator:

```bash
composer require --dev knuckleswtf/scribe
```

Publish the configuration:

```bash
php artisan vendor:publish --provider="Knuckles\Scribe\ScribeServiceProvider" --tag=scribe-config
```

## Configuration

The package includes a pre-configured `.apidoc.php` file with optimal settings for documenting the DB Tool API.

Key configuration features:
- **OpenAPI/Swagger support** for modern API documentation
- **Postman collection generation** for testing
- **Custom security annotations** highlighting PII masking and tenant isolation
- **Response structure documentation** with unified format examples

## phpDoc Annotations Used

### Service Provider (`DBToolServiceProvider`)

The service provider includes comprehensive API documentation with:

```php
/**
 * @apiResource Database Query Tool
 * @apiName db.query
 * @apiDescription Execute safe SELECT queries with security controls
 * @apiVersion 1.0.0
 * 
 * @apiParam {string} model Database model/table name (must be whitelisted)
 * @apiParam {string} tenant Tenant ID for multi-tenant data isolation
 * @apiParam {string[]} [select] Array of field names to select
 * @apiParam {object[]} [where] Array of WHERE conditions
 * @apiParam {object} [order] ORDER BY clause with field and direction
 * @apiParam {integer} [limit] Maximum number of results (max: 1000)
 * @apiParam {integer} [offset] Number of results to skip for pagination
 * 
 * @apiSuccess {string} answer Human-readable summary of query results
 * @apiSuccess {object[]} data_preview Array of result rows
 * @apiSuccess {object[]} highlights Key query conditions applied
 * @apiSuccess {string} context Query execution context
 * @apiSuccess {object[]} annotations Security and PII metadata
 * @apiSuccess {object[]} warnings Performance warnings
 * @apiSuccess {object} tech Technical metadata
 */
```

### Query Service (`QueryService`)

Detailed method documentation with:

```php
/**
 * Execute a secure database query
 * 
 * @param array<string, mixed> $params Query parameters
 * @return array<string, mixed> Unified response structure
 * 
 * @throws \InvalidArgumentException If validation fails
 * @throws \RuntimeException If query execution fails
 * 
 * @apiDescription Execute a secure SELECT query with validation
 * @security Enforces tenant isolation and PII masking
 */
```

### Test Documentation

Comprehensive test annotations for quality assurance:

```php
/**
 * @test
 * @testdox Execute basic query with tenant and date filtering
 * @covers ::execute
 * @covers ::validateParams
 * @security Critical test for multi-tenant data isolation
 */
```

## Generating Documentation

Generate the complete API documentation:

```bash
php artisan scribe:generate
```

This creates:
- **HTML documentation** in `public/docs/`
- **OpenAPI specification** in `public/docs/openapi.yaml`
- **Postman collection** in `public/docs/collection.json`

## Key Features Documented

### 1. Security Controls
- **Tenant isolation** requirements and implementation
- **Date filtering** mandatory for preventing full scans
- **Field whitelisting** to control data exposure
- **PII masking** patterns and examples

### 2. Query DSL
- **Supported operators** with examples
- **Parameter validation** rules and constraints
- **Response structure** with all required fields
- **Error handling** with structured error responses

### 3. Usage Examples

The documentation includes comprehensive examples:

#### Basic Query
```json
{
  "model": "users",
  "tenant": "tenant-123",
  "select": ["id", "name", "email"],
  "where": [
    {"field": "status", "operator": "=", "value": "active"},
    {"field": "created_at", "operator": ">=", "value": "2024-01-01"}
  ],
  "order": {"field": "created_at", "direction": "DESC"},
  "limit": 50
}
```

#### Success Response
```json
{
  "answer": "Found 25 active users created after 2024-01-01",
  "data_preview": [
    {"id": 1, "name": "John Doe", "email": "jo***@example.com"}
  ],
  "highlights": [
    {"field": "status", "condition": "=", "value": "active"}
  ],
  "context": "Query executed on users table for tenant tenant-123",
  "annotations": [
    {"type": "pii_masking", "message": "Email fields masked for privacy"}
  ],
  "warnings": [],
  "tech": {
    "row_count": 25,
    "exec_ms": 42.5,
    "audit_id": "uuid-here"
  }
}
```

### 4. Security Annotations

Special security annotations highlight:

- **@security** tags for security-critical methods
- **PII protection** mechanisms and examples
- **Tenant isolation** validation and testing
- **Access control** validation and error handling

## Documentation Structure

The generated documentation includes:

1. **Introduction** - Package overview and security features
2. **Authentication** - Integration with OpenAI Responses Core
3. **Database Query Tool** - Complete API reference
4. **Query DSL Reference** - Parameter specifications
5. **Response Format** - Unified response structure
6. **Security Features** - PII masking and tenant isolation
7. **Error Handling** - Error responses and validation
8. **Examples** - Comprehensive usage examples

## Testing Documentation

The test suite documentation provides:

- **Test coverage** information
- **Security test scenarios** 
- **PII masking validation**
- **Multi-tenant isolation verification**
- **Performance and validation tests**

## Custom Annotations

The package uses custom annotations for enhanced documentation:

- `@security` - Highlights security implications
- `@apiResource` - Groups related API functionality  
- `@testdox` - Human-readable test descriptions
- `@covers` - Method coverage tracking

## Integration with OpenAI

The documentation explains how the tool integrates with the OpenAI Responses Core package:

1. **Tool Registration** - Automatic registration process
2. **Parameter Schema** - OpenAI-compatible parameter definitions
3. **Response Format** - Unified response structure
4. **Error Handling** - Structured error responses
5. **Security Model** - How security is enforced

## Viewing Documentation

After generation, access the documentation at:

- **HTML Docs**: `http://localhost:8000/docs/`
- **OpenAPI**: `http://localhost:8000/docs/openapi.yaml`
- **Postman**: Download from `public/docs/collection.json`

The documentation is fully interactive with:
- **Try it out** functionality
- **Parameter validation**
- **Response examples**
- **Error scenarios**
- **Security warnings**

This comprehensive documentation ensures developers understand both the functionality and security implications of the database query tool.
