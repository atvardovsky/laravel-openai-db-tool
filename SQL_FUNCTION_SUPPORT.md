# SQL Function Support Implementation

## Overview
The query service now fully supports SQL date functions in SELECT, GROUP BY, and ORDER BY clauses while maintaining strict security validation.

## How It Works

### 1. Validation Layer
**`extractFieldFromFunction(string $field): string`**
- Detects SQL date functions using regex patterns
- Extracts underlying field name (e.g., `created_at` from `YEAR(created_at)`)
- Returns original field if no function detected

**Supported Patterns:**
```php
DATE_TRUNC\s*\(\s*'[^']+'\s*,\s*([a-zA-Z0-9_.]+)\s*\)  // DATE_TRUNC('month', created_at)
(?:YEAR|MONTH|DAY|HOUR|MINUTE|SECOND)\s*\(\s*([a-zA-Z0-9_.]+)\s*\)  // YEAR(created_at)
DATE_FORMAT\s*\(\s*([a-zA-Z0-9_.]+)\s*,\s*'[^']+'\s*\)  // DATE_FORMAT(created_at, '%Y-%m')
DATE\s*\(\s*([a-zA-Z0-9_.]+)\s*\)  // DATE(created_at)
```

### 2. Security Flow
```
Query Parameter: "DATE_TRUNC('month', created_at)"
    ↓
extractFieldFromFunction()
    ↓
Extracted Field: "created_at"
    ↓
validateFieldAccess("created_at", model, joins)
    ↓
Check: is "created_at" in allowed_fields? ✅
    ↓
Allow: "DATE_TRUNC('month', created_at)" in query
```

### 3. Query Building
Laravel's query builder automatically handles SQL expressions:
```php
$query->select(["DATE_TRUNC('month', created_at)"]);
$query->groupBy(["DATE_TRUNC('month', created_at)"]);  
$query->orderBy("DATE_TRUNC('month', created_at)", 'DESC');
```

## Example Queries

### Most Profitable Month (PostgreSQL)
```json
{
  "model": "payments",
  "select": ["DATE_TRUNC('month', created_at) as month"],
  "aggregate": [{
    "function": "SUM",
    "field": "amount_cents",
    "alias": "total_revenue"
  }],
  "group_by": ["DATE_TRUNC('month', created_at)"],
  "order": {
    "field": "total_revenue",
    "direction": "DESC"
  },
  "limit": 1
}
```

**Generated SQL:**
```sql
SELECT DATE_TRUNC('month', created_at) as month, 
       SUM(amount_cents) as total_revenue
FROM payments
GROUP BY DATE_TRUNC('month', created_at)
ORDER BY total_revenue DESC
LIMIT 1
```

### Sales by Year (MySQL)
```json
{
  "model": "orders",
  "select": ["YEAR(created_at) as year"],
  "aggregate": [{
    "function": "COUNT",
    "field": "id",
    "alias": "order_count"
  }],
  "group_by": ["YEAR(created_at)"],
  "order": {
    "field": "year",
    "direction": "DESC"
  }
}
```

**Generated SQL:**
```sql
SELECT YEAR(created_at) as year,
       COUNT(id) as order_count
FROM orders
GROUP BY YEAR(created_at)
ORDER BY year DESC
```

### With JOINs and Qualified Fields
```json
{
  "model": "orders",
  "select": [
    "users.name",
    "DATE_TRUNC('month', orders.created_at) as month"
  ],
  "aggregate": [{
    "function": "SUM",
    "field": "orders.total_cents",
    "alias": "total_spent"
  }],
  "joins": [{
    "type": "inner",
    "table": "users",
    "first": "orders.user_id",
    "second": "users.id"
  }],
  "group_by": [
    "users.id",
    "users.name",
    "DATE_TRUNC('month', orders.created_at)"
  ],
  "order": {
    "field": "total_spent",
    "direction": "DESC"
  },
  "limit": 10
}
```

## AI Prompt Instructions

Added to `ConversationAwareQueryHelper`:

```
DATE GROUPING - For Monthly/Yearly Analysis:
- For PostgreSQL: Use DATE_TRUNC('month', created_at) in group_by
- For MySQL: Use YEAR(created_at) and MONTH(created_at) in group_by
- Example 'most profitable month': {
    "model": "payments",
    "select": ["DATE_TRUNC('month', created_at)"],
    "aggregate": [{"function": "SUM", "field": "amount_cents", "alias": "total"}],
    "group_by": ["DATE_TRUNC('month', created_at)"],
    "order": {"field": "total", "direction": "DESC"},
    "limit": 1
  }
- The date function extracts the underlying field (created_at) for validation,
  then applies the function in the query
```

## Security Guarantees

✅ **Only whitelisted fields** can be used in functions
✅ **No arbitrary SQL** - only predefined function patterns allowed
✅ **Injection protection** - regex patterns ensure safe function syntax
✅ **Consistent validation** - all paths use centralized `validateFieldAccess()`
✅ **JOIN safety** - JOIN conditions excluded from function support (must be raw fields)

## Validation Coverage

| Component | Method | Function Support | Status |
|-----------|--------|------------------|--------|
| SELECT | `validateSelectFields()` | ✅ Yes | Refactored to use `validateFieldAccess()` |
| WHERE | `validateWhereConditions()` | ✅ Yes* | Uses `validateFieldAccess()` |
| GROUP BY | `validateGroupBy()` | ✅ Yes | Uses `validateFieldAccess()` |
| ORDER BY | `validateOrder()` | ✅ Yes | Refactored to use `validateFieldAccess()` |
| Aggregates | `validateAggregates()` | ✅ Yes | Uses `validateFieldAccess()` |
| JOINs | `validateJoinField()` | ❌ No | Intentionally excluded |

\* WHERE functions are validated but not explicitly needed in current use cases

## Testing

### Manual Test Cases
1. ✅ `DATE_TRUNC('month', created_at)` in GROUP BY
2. ✅ `YEAR(created_at)` in SELECT
3. ✅ `MONTH(created_at)` in ORDER BY
4. ✅ Mixed qualified fields: `DATE_TRUNC('month', payments.created_at)`
5. ✅ Invalid field in function: `YEAR(invalid_field)` → Rejected ❌
6. ✅ Non-whitelisted function: `EXTRACT(YEAR FROM created_at)` → Treated as regular field, rejected ❌

### Error Scenarios
```json
// Invalid: Field not in whitelist
{
  "model": "users",
  "group_by": ["YEAR(secret_field)"]
}
// Error: Field 'secret_field' is not allowed for model 'users'

// Invalid: Unsupported function
{
  "model": "users", 
  "group_by": ["EXTRACT(YEAR FROM created_at)"]
}
// Error: Field 'EXTRACT(YEAR FROM created_at)' is not allowed...
```

## Performance Considerations

- Date functions are executed at database level (efficient)
- Indexes on date columns improve GROUP BY performance
- Consider materialized views for frequently-used date groupings
- LIMIT clauses prevent excessive result sets

## Future Enhancements

1. **More Functions**: Add support for `EXTRACT()`, `TIMESTAMPDIFF()`, `AGE()`
2. **Math Functions**: `ROUND()`, `FLOOR()`, `CEIL()` for numeric calculations
3. **String Functions**: `CONCAT()`, `SUBSTRING()` for text manipulation
4. **Nested Functions**: `YEAR(DATE(created_at))`
5. **Custom Function Registry**: Allow configurable function patterns

## Database Compatibility

| Function | PostgreSQL | MySQL | SQLite |
|----------|-----------|-------|--------|
| `DATE_TRUNC()` | ✅ | ❌ | ❌ |
| `YEAR()` | ❌ | ✅ | ✅ |
| `MONTH()` | ❌ | ✅ | ✅ |
| `DATE_FORMAT()` | ❌ | ✅ | ❌ |
| `DATE()` | ✅ | ✅ | ✅ |

**Recommendation**: AI should detect database type from config or use database-agnostic approaches.

## Conclusion

The implementation successfully supports SQL date functions while maintaining:
- ✅ Security (field whitelisting)
- ✅ Flexibility (multiple function types)
- ✅ Maintainability (centralized validation)
- ✅ Extensibility (easy to add new functions)

All AI-generated queries with date grouping will now work correctly! 🎉
