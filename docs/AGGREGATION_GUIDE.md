# Aggregation Queries Guide

The Laravel OpenAI DB Tool supports aggregate functions for counting, summing, averaging, and finding min/max values in your data.

## Supported Aggregate Functions

- **COUNT** - Count records (use `*` for COUNT(*))
- **SUM** - Sum numeric values
- **AVG** - Calculate average
- **MIN** - Find minimum value
- **MAX** - Find maximum value

## Basic Aggregation

### Count All Records

```json
{
  "model": "users",
  "tenant": "tenant-123",
  "aggregate": [
    {"function": "COUNT", "field": "*", "alias": "user_count"}
  ]
}
```

**Response:**
```json
{
  "data_preview": [
    {"user_count": 150}
  ],
  "answer": "Found 1 record in users",
  "tech": {"row_count": 1}
}
```

### Sum Values

```json
{
  "model": "orders",
  "tenant": "tenant-123",
  "aggregate": [
    {"function": "SUM", "field": "total_amount", "alias": "total_revenue"}
  ]
}
```

### Multiple Aggregations

```json
{
  "model": "orders",
  "tenant": "tenant-123",
  "aggregate": [
    {"function": "COUNT", "field": "*", "alias": "order_count"},
    {"function": "SUM", "field": "total_amount", "alias": "total_revenue"},
    {"function": "AVG", "field": "total_amount", "alias": "avg_order_value"}
  ]
}
```

## Grouped Aggregations

Use `group_by` to aggregate by categories:

### Count by Status

```json
{
  "model": "users",
  "tenant": "tenant-123",
  "aggregate": [
    {"function": "COUNT", "field": "*", "alias": "count"}
  ],
  "group_by": ["status"],
  "where": [
    {"field": "created_at", "operator": ">=", "value": "2024-01-01"}
  ]
}
```

**Response:**
```json
{
  "data_preview": [
    {"status": "active", "count": 120},
    {"status": "inactive", "count": 30}
  ]
}
```

### Revenue by Customer

```json
{
  "model": "orders",
  "tenant": "tenant-123",
  "aggregate": [
    {"function": "SUM", "field": "total_amount", "alias": "revenue"},
    {"function": "COUNT", "field": "*", "alias": "order_count"}
  ],
  "group_by": ["customer_id"],
  "where": [
    {"field": "order_date", "operator": ">=", "value": "2024-01-01"}
  ],
  "order": {"field": "revenue", "direction": "DESC"},
  "limit": 10
}
```

### Multiple Grouping Fields

```json
{
  "model": "orders",
  "tenant": "tenant-123",
  "aggregate": [
    {"function": "SUM", "field": "total_amount", "alias": "total"}
  ],
  "group_by": ["status", "customer_id"],
  "where": [
    {"field": "order_date", "operator": "BETWEEN", "value": ["2024-01-01", "2024-12-31"]}
  ]
}
```

## Aggregations with Filters

Combine aggregations with WHERE conditions:

```json
{
  "model": "users",
  "tenant": "tenant-123",
  "aggregate": [
    {"function": "COUNT", "field": "*", "alias": "active_users"}
  ],
  "where": [
    {"field": "status", "operator": "=", "value": "active"},
    {"field": "created_at", "operator": ">=", "value": "2024-01-01"}
  ]
}
```

## Security & Validation

### Field Validation
- Aggregate fields must be in `allowed_fields` (except `*` for COUNT)
- GROUP BY fields must be whitelisted

### Date Filter Exemption
- Simple aggregates (without GROUP BY) don't require date filters
- Grouped aggregations still require date filters for security

### Limits
- Maximum 5 fields in GROUP BY (configurable via `max_group_by_fields`)
- Aggregate functions limited to: COUNT, SUM, AVG, MIN, MAX

## Configuration

In `config/db_tool.php`:

```php
'security' => [
    'allowed_aggregates' => ['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'],
    'max_group_by_fields' => 5,
]
```

## Common Use Cases

### Dashboard Metrics
```json
{
  "model": "orders",
  "tenant": "tenant-123",
  "aggregate": [
    {"function": "COUNT", "field": "*", "alias": "total_orders"},
    {"function": "SUM", "field": "total_amount", "alias": "revenue"},
    {"function": "AVG", "field": "total_amount", "alias": "avg_order"}
  ],
  "where": [
    {"field": "order_date", "operator": ">=", "value": "2024-01-01"}
  ]
}
```

### User Activity Report
```json
{
  "model": "users",
  "tenant": "tenant-123",
  "aggregate": [
    {"function": "COUNT", "field": "*", "alias": "users"}
  ],
  "group_by": ["status"],
  "where": [
    {"field": "created_at", "operator": "BETWEEN", "value": ["2024-01-01", "2024-12-31"]}
  ]
}
```

### Sales Analysis
```json
{
  "model": "orders",
  "tenant": "tenant-123",
  "aggregate": [
    {"function": "COUNT", "field": "*", "alias": "orders"},
    {"function": "SUM", "field": "total_amount", "alias": "revenue"}
  ],
  "group_by": ["status"],
  "where": [
    {"field": "order_date", "operator": ">=", "value": "2024-01-01"}
  ],
  "order": {"field": "revenue", "direction": "DESC"}
}
```

## Error Handling

### Invalid Function
```json
{
  "answer": "Query failed: Aggregate function 'INVALID' is not allowed",
  "warnings": [{"type": "execution_failed"}]
}
```

### Invalid Field
```json
{
  "answer": "Query failed: Field 'invalid_field' is not allowed for model 'users'",
  "warnings": [{"type": "execution_failed"}]
}
```

### Too Many GROUP BY Fields
```json
{
  "answer": "Query failed: Cannot group by more than 5 fields",
  "warnings": [{"type": "execution_failed"}]
}
```
