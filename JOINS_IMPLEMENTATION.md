# JOIN Implementation Plan

## Configuration Structure

```php
'joins' => [
    'type' => 'inner', // inner, left, right, cross
    'table' => 'orders',
    'first' => 'users.id',
    'operator' => '=',
    'second' => 'orders.customer_id'
]
```

## Security Considerations
1. Validate joined table is whitelisted
2. Validate join fields are in allowed_fields for respective models
3. Qualify all field names with table name to avoid ambiguity
4. Allow selecting fields from joined tables

## Implementation Steps
1. Add joins parameter to tool schema
2. Add validateJoins() method
3. Modify buildQuery() to handle joins
4. Update field validation to support table.field notation
5. Update PII masking to work with qualified field names
