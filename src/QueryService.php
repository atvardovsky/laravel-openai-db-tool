<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool;

use Atvardovsky\LaravelOpenAIDBTool\Services\PiiMaskingService;
use Atvardovsky\LaravelOpenAIDBTool\Services\ConversationStateService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Carbon\Carbon;

/**
 * Secure Database Query Service
 * 
 * Provides a secure DSL for executing SELECT queries with comprehensive security controls,
 * PII masking and audit logging. This service is the core component
 * that processes database queries from the OpenAI tool interface.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @api
 * @group Database Services
 * 
 * Security Features:
 * - Date filtering requirements prevent full table scans
 * - Field whitelisting controls data exposure
 * - PII masking protects sensitive information
 * - Operator restrictions prevent SQL injection
 * - Comprehensive audit logging with unique IDs
 * 
 * Supported Query Operations:
 * - SELECT with field filtering
 * - WHERE conditions with multiple operators
 * - ORDER BY with direction control
 * - LIMIT and OFFSET for pagination
 * 
 * Response Format:
 * All queries return a unified response structure with answer summary,
 * data preview, highlights, context, annotations, warnings, and technical metadata.
 */
class QueryService
{
    /**
     * Configuration array loaded from db_tool config
     * 
     * @var array<string, mixed> Contains security settings, whitelisted models, PII masking rules
     */
    private array $config;

    /**
     * PII masking service for data protection
     * 
     * @var PiiMaskingService
     */
    private PiiMaskingService $piiMaskingService;

    /**
     * Conversation state service for context management
     * 
     * @var ConversationStateService
     */
    private ConversationStateService $conversationStateService;

    /**
     * Initialize the Query Service
     * 
     * Loads configuration from Laravel's config system including security rules,
     * whitelisted models, PII masking patterns, and response formatting options.
     * 
     * @param PiiMaskingService|null $piiMaskingService PII masking service (auto-resolved if null)
     * @param ConversationStateService|null $conversationStateService Conversation state service (auto-resolved if null)
     * @return void
     * 
     * @throws \RuntimeException If configuration cannot be loaded
     */
    public function __construct(?PiiMaskingService $piiMaskingService = null, ?ConversationStateService $conversationStateService = null)
    {
        $this->config = config('db_tool');
        $this->piiMaskingService = $piiMaskingService ?? app(PiiMaskingService::class);
        $this->conversationStateService = $conversationStateService ?? app(ConversationStateService::class);
    }

    /**
     * Execute a secure database query
     * 
     * Main entry point for query execution. Validates parameters, applies security controls,
     * executes the query, applies PII masking, and returns a formatted response with
     * comprehensive metadata and audit information.
     * 
     * @param array<string, mixed> $params Query parameters including model, select, where, order, limit, offset
     * @return array<string, mixed> Unified response with answer, data_preview, highlights, context, annotations, warnings, tech
     * 
     * @throws \InvalidArgumentException If required parameters are missing or invalid
     * @throws \RuntimeException If query execution fails
     * 
     * @apiDescription Execute a secure SELECT query with comprehensive validation and PII masking
     * @apiParam {string} $params.model Database model/table name (must be whitelisted)
     * @apiParam {string} [$params.conversation_id] Conversation ID for context tracking (optional)
     * @apiParam {string[]} [$params.select] Fields to select (optional, defaults to all allowed)
     * @apiParam {array} [$params.where] WHERE conditions array
     * @apiParam {array} [$params.order] ORDER BY specification
     * @apiParam {int} [$params.limit] Result limit (max 1000)
     * @apiParam {int} [$params.offset] Pagination offset
     * 
     * @apiSuccess {string} answer Human-readable query result summary
     * @apiSuccess {array} data_preview Preview of result rows (up to 10)
     * @apiSuccess {array} highlights Key query conditions applied
     * @apiSuccess {string} context Query execution context description
     * @apiSuccess {array} annotations Security and PII masking metadata
     * @apiSuccess {array} warnings Execution warnings and recommendations
     * @apiSuccess {array} tech Technical metadata with performance and audit info
     */
    public function execute(array $params): array
    {
        $startTime = microtime(true);
        $auditId = Str::uuid();

        try {
            if ($this->config['logging']['enabled'] ?? false) {
                Log::channel($this->config['logging']['channel'] ?? 'stack')->info('DB Query Tool execution started', [
                    'audit_id' => $auditId,
                    'params' => $this->sanitizeParamsForLog($params),
                    // SECURITY: Removed RAW_PARAMS to prevent PII leaks in logs
                ]);
            }

            // SECURITY: Normalize WHERE conditions before validation to ensure consistency
            if (isset($params['where'])) {
                $params['where'] = $this->normalizeWhereConditions($params['where']);
            }

            $this->validateParams($params);
            $modelConfig = $this->getModelConfig($params['model']);

            $query = $this->buildQuery($params, $modelConfig);
            $results = $query->get();

            // Convert stdClass objects to arrays (Query Builder returns stdClass)
            $results = json_decode(json_encode($results), true);

            $maskedResults = $this->piiMaskingService->maskResults($results, $modelConfig);
            $response = $this->formatResponse($maskedResults, $params, $modelConfig, $startTime, (string) $auditId);

            // Store query result in conversation context
            if (isset($params['conversation_id']) && ($this->config['memory']['enabled'] ?? true)) {
                $resultRef = $this->conversationStateService->storeQueryResult(
                    $response,
                    $params,
                    $params['conversation_id'],
                    $params['user_id'] ?? auth()->id(),
                    $params['first_query'] ?? null
                );
                $response['tech']['result_ref'] = $resultRef;
                $response['tech']['conversation_id'] = $params['conversation_id'];
            }

            if ($this->config['logging']['enabled'] ?? false) {
                Log::channel($this->config['logging']['channel'] ?? 'stack')->info('DB Query Tool execution completed', [
                    'audit_id' => $auditId,
                    'row_count' => count($results),
                    'exec_time' => $response['tech']['exec_ms']
                ]);
            }

            return $response;

        } catch (\Exception $e) {
            $execTime = round((microtime(true) - $startTime) * 1000, 2);

            if ($this->config['logging']['enabled'] ?? false) {
                Log::channel($this->config['logging']['channel'] ?? 'stack')->error('DB Query Tool execution failed', [
                    'audit_id' => $auditId,
                    'error' => $e->getMessage(),
                    'exec_time' => $execTime
                ]);
            }

            return $this->formatErrorResponse($e, $execTime, (string) $auditId);
        }
    }

    /**
     * Validate query parameters for security and correctness
     * 
     * Performs comprehensive validation including:
     * - Model whitelist verification
     * - Mandatory date filter validation (if enabled)
     * - Field whitelist verification
     * - Operator validation
     * - Limit bounds checking
     * 
     * @param array<string, mixed> $params Query parameters to validate
     * @return void
     * 
     * @throws \InvalidArgumentException If any validation rule fails
     * 
     * @security Critical security validations:
     *           - Prevents access to non-whitelisted models
     *           - Requires date filtering to prevent full scans
     *           - Validates field access permissions
     */
    private function validateParams(array $params): void
    {
        if (empty($params['model'])) {
            throw new \InvalidArgumentException('Model parameter is required');
        }

        if (!isset($this->config['whitelisted_models'][$params['model']])) {
            throw new \InvalidArgumentException("Model '{$params['model']}' is not whitelisted");
        }

        if ($this->config['security']['require_date_filter']) {
            $this->validateDateFilter($params);
        }

        if (isset($params['limit']) && $params['limit'] > $this->config['security']['max_limit']) {
            throw new \InvalidArgumentException("Limit cannot exceed {$this->config['security']['max_limit']}");
        }

        if (isset($params['where'])) {
            // Normalize WHERE conditions (auto-correct common AI mistakes)
            $params['where'] = $this->normalizeWhereConditions($params['where']);
            $this->validateWhereConditions($params['where'], $params['model'], $params['joins'] ?? []);
        }

        // Skip select validation when using aggregates (they build their own select)
        if (isset($params['select']) && !isset($params['aggregate'])) {
            $this->validateSelectFields($params['select'], $params['model'], $params['joins'] ?? []);
        }

        if (isset($params['order'])) {
            $this->validateOrder($params['order'], $params['model'], $params);
        }

        if (isset($params['limit'])) {
            $this->validateLimit($params['limit']);
        }

        if (isset($params['offset'])) {
            $this->validateOffset($params['offset']);
        }

        if (isset($params['aggregate'])) {
            $this->validateAggregates($params['aggregate'], $params['model'], $params['joins'] ?? []);
        }

        if (isset($params['group_by'])) {
            $this->validateGroupBy($params['group_by'], $params['model'], $params['joins'] ?? []);
        }

        if (isset($params['joins'])) {
            $this->validateJoins($params['joins'], $params['model']);
        }
    }

    private function validateDateFilter(array $params): void
    {
        // Allow aggregate queries without date filter if limited
        $allowAggregateBypass = $this->config['security']['allow_aggregate_without_date_filter'] ?? true;
        if ($allowAggregateBypass && isset($params['aggregate']) && isset($params['limit'])) {
            // Aggregate queries like "best buyer" don't need date filters
            \Log::info('Date filter bypassed for limited aggregate query', [
                'model' => $params['model'],
                'limit' => $params['limit'],
                'has_group_by' => isset($params['group_by']),
                'has_order' => isset($params['order'])
            ]);
            return;
        }

        $hasDateFilter = false;
        $modelConfig = $this->getModelConfig($params['model']);
        $baseTable = $modelConfig['table'];
        $dateField = $modelConfig['date_field'];
        $safeOperators = $this->config['security']['safe_date_operators'] ?? ['>=', '>', '<', '<=', 'BETWEEN'];

        if (isset($params['where'])) {
            foreach ($params['where'] as $condition) {
                // Accept both unqualified and qualified base table date field
                if (
                    ($condition['field'] === $dateField ||
                        $condition['field'] === "{$baseTable}.{$dateField}") &&
                    in_array($condition['operator'], $safeOperators)
                ) {
                    $hasDateFilter = true;
                    break;
                }
            }
        }

        if (!$hasDateFilter) {
            throw new \InvalidArgumentException(
                'Date filter is required for security. ' .
                'Hint: Use operators like >=, >, <, <=, or BETWEEN on date field. ' .
                'Or for aggregate queries, ensure you have aggregate + limit parameters.'
            );
        }
    }

    private function validateWhereConditions(array $conditions, string $model, array $joins = []): void
    {
        $allowedOperators = $this->config['security']['allowed_operators'];

        foreach ($conditions as $condition) {
            if (!isset($condition['field']) || !isset($condition['operator'])) {
                throw new \InvalidArgumentException('Where conditions must have field and operator');
            }

            $this->validateFieldAccess($condition['field'], $model, $joins);

            if (!in_array($condition['operator'], $allowedOperators)) {
                throw new \InvalidArgumentException("Operator '{$condition['operator']}' is not allowed");
            }

            // Validate value presence and type based on operator
            $this->validateWhereValue($condition, $model);
        }
    }

    /**
     * Validate WHERE condition values based on operator
     * 
     * @param array<string, mixed> $condition WHERE condition
     * @param string $model Model name for context
     * @return void
     * 
     * @throws \InvalidArgumentException If value is invalid for operator
     */
    private function validateWhereValue(array $condition, string $model): void
    {
        $operator = $condition['operator'];
        $value = $condition['value'] ?? null;

        switch ($operator) {
            case 'IS_NULL':
            case 'IS_NOT_NULL':
                // These operators don't require a value
                break;

            case 'IN':
                if (!is_array($value)) {
                    throw new \InvalidArgumentException("IN operator requires array value, got " . gettype($value) . ". Hint: Use normalizeWhereConditions() or pass ['value1', 'value2']");
                }

                $maxInValues = $this->config['security']['max_in_values'] ?? 100;
                if (count($value) > $maxInValues) {
                    throw new \InvalidArgumentException("IN operator cannot have more than {$maxInValues} values");
                }

                if (empty($value)) {
                    throw new \InvalidArgumentException("IN operator cannot have empty array");
                }
                break;

            case 'BETWEEN':
                if (!is_array($value) || count($value) !== 2) {
                    throw new \InvalidArgumentException("BETWEEN operator requires array with exactly 2 values");
                }

                // Ensure values are orderable (both numeric or both string)
                if (is_numeric($value[0]) && is_numeric($value[1])) {
                    if ($value[0] > $value[1]) {
                        throw new \InvalidArgumentException("BETWEEN values must be in ascending order");
                    }
                } elseif (is_string($value[0]) && is_string($value[1])) {
                    if (strcmp($value[0], $value[1]) > 0) {
                        throw new \InvalidArgumentException("BETWEEN values must be in ascending order");
                    }
                }
                break;

            case '=':
            case '!=':
            case '>':
            case '>=':
            case '<':
            case '<=':
            case 'LIKE':
            case 'STARTS_WITH':
                if ($value === null || $value === '') {
                    throw new \InvalidArgumentException("Operator '{$operator}' requires a non-empty value");
                }
                break;
        }
    }

    /**
     * Normalize WHERE conditions to auto-correct common AI mistakes
     * 
     * @param array $conditions WHERE conditions array
     * @return array Normalized conditions
     */
    private function normalizeWhereConditions(array $conditions): array
    {
        foreach ($conditions as $key => &$condition) {
            if (!isset($condition['operator'])) {
                continue;
            }

            $operator = strtoupper($condition['operator']);
            $value = $condition['value'] ?? null;

            // 1. Auto-correct NULL comparisons to IS_NULL/IS_NOT_NULL
            if ($value === null || $value === 'null' || $value === 'NULL') {
                if (in_array($operator, ['=', '==', 'IS'])) {
                    $condition['operator'] = 'IS_NULL';
                    unset($condition['value']);
                    \Log::info('Auto-corrected NULL comparison to IS_NULL', ['field' => $condition['field'] ?? 'unknown']);
                } elseif (in_array($operator, ['!=', '<>', 'IS NOT'])) {
                    $condition['operator'] = 'IS_NOT_NULL';
                    unset($condition['value']);
                    \Log::info('Auto-corrected NULL comparison to IS_NOT_NULL', ['field' => $condition['field'] ?? 'unknown']);
                }
                continue;
            }

            // 2. IN operator normalization
            if ($operator === 'IN' && isset($condition['value'])) {
                // Handle comma-separated string: "a,b,c" => ['a','b','c']
                if (is_string($value) && str_contains($value, ',')) {
                    $values = array_map('trim', explode(',', $value));
                    $values = array_filter($values, fn($v) => $v !== '');
                    $values = array_unique($values);
                    $condition['value'] = array_values($values);
                    
                    // If filtering resulted in empty array, mark for removal
                    if (empty($condition['value'])) {
                        $condition['_remove'] = true;
                        \Log::info('Empty IN condition marked for removal', [
                            'field' => $condition['field'] ?? 'unknown'
                        ]);
                        continue;
                    }
                    
                    \Log::info('IN operator auto-corrected from CSV string to array', [
                        'original' => $value,
                        'corrected' => $condition['value']
                    ]);
                }
                // Handle single value: "x" => ['x']
                elseif (!is_array($value)) {
                    // Skip if value is empty or invalid (garbage from AI)
                    if ($value === '' || $value === null || strlen((string)$value) <= 2) {
                        $condition['_remove'] = true;
                        \Log::info('Invalid IN value marked for removal', [
                            'value' => $value,
                            'field' => $condition['field'] ?? 'unknown'
                        ]);
                    } else {
                        $condition['value'] = [$value];
                        \Log::info('IN operator auto-corrected from single value to array', [
                            'value' => $value,
                            'field' => $condition['field'] ?? 'unknown'
                        ]);
                    }
                }
                // Handle empty array - mark for removal instead of error
                elseif (empty($value)) {
                    $condition['_remove'] = true;
                    \Log::info('Empty IN array condition marked for removal', [
                        'field' => $condition['field'] ?? 'unknown'
                    ]);
                }
            }

            // 3. BETWEEN operator normalization
            if ($operator === 'BETWEEN' && isset($condition['value'])) {
                // Handle comma-separated string: "a,b" => ['a','b']
                if (is_string($value) && str_contains($value, ',')) {
                    $values = array_map('trim', explode(',', $value, 2));
                    if (count($values) === 2) {
                        $condition['value'] = $values;
                        \Log::info('BETWEEN operator auto-corrected from CSV string', [
                            'original' => $value,
                            'corrected' => $condition['value']
                        ]);
                    }
                }
                // Handle reversed order (swap to ascending)
                if (is_array($value) && count($value) === 2) {
                    if (
                        (is_numeric($value[0]) && is_numeric($value[1]) && $value[0] > $value[1]) ||
                        (is_string($value[0]) && is_string($value[1]) && $value[0] > $value[1])
                    ) {
                        $condition['value'] = [$value[1], $value[0]];
                        \Log::info('BETWEEN values auto-swapped to ascending order', [
                            'original' => [$value[0], $value[1]],
                            'corrected' => $condition['value']
                        ]);
                    }
                }
            }

            // 4. LIKE operator: ensure value is string
            if (in_array($operator, ['LIKE', 'STARTS_WITH', 'ENDS_WITH']) && isset($condition['value'])) {
                if (!is_string($value)) {
                    $condition['value'] = (string) $value;
                }
            }
        }
        
        // Remove conditions marked for removal (empty IN arrays, etc.)
        $conditions = array_filter($conditions, fn($c) => !isset($c['_remove']));
        
        return array_values($conditions); // Re-index array
    }

    private function validateSelectFields(array $fields, string $model, array $joins = []): void
    {
        foreach ($fields as $field) {
            // Skip validation for aggregate expressions (contains parentheses)
            if (preg_match('/^(COUNT|SUM|AVG|MIN|MAX)\s*\(/i', $field)) {
                throw new \InvalidArgumentException(
                    "Aggregate expressions should use the 'aggregate' parameter, not 'select'. " .
                    "Example: {\"aggregate\": [{\"function\": \"COUNT\", \"field\": \"id\", \"alias\": \"user_count\"}]}"
                );
            }

            // Check for date functions - allow them in SELECT (for grouping display)
            $actualField = $this->extractFieldFromFunction($field);

            // If a function was detected, validate the extracted field instead
            if ($actualField !== $field) {
                $this->validateFieldAccess($actualField, $model, $joins);
            } else {
                // Regular field validation using centralized method
                $this->validateFieldAccess($field, $model, $joins);
            }
        }
    }

    /**
     * Validate ORDER BY parameters
     * 
     * @param array<string, mixed> $order Order specification
     * @param string $model Model name for field validation
     * @param array<string, mixed> $params Full query parameters (to check for aggregate aliases)
     * @return void
     * 
     * @throws \InvalidArgumentException If field not allowed or direction invalid
     * @security Prevents SQL injection through ORDER BY clause
     */
    private function validateOrder(array $order, string $model, array $params = []): void
    {
        if (!isset($order['field']) || empty($order['field'])) {
            throw new \InvalidArgumentException('ORDER BY must specify a field');
        }

        $orderField = $order['field'];

        // Check if ordering by an aggregate alias
        if (isset($params['aggregate'])) {
            foreach ($params['aggregate'] as $aggregate) {
                $alias = $aggregate['alias'] ?? strtolower($aggregate['function']) . '_' . $aggregate['field'];
                if ($orderField === $alias) {
                    return; // Valid - ordering by aggregate alias
                }
            }
        }

        // Check if ordering by a group by field (including date functions)
        if (isset($params['group_by']) && in_array($orderField, $params['group_by'])) {
            return; // Valid - ordering by grouped field
        }

        // Check for date functions in order field
        $actualField = $this->extractFieldFromFunction($orderField);

        // If a function was detected, validate the extracted field
        if ($actualField !== $orderField) {
            $this->validateFieldAccess($actualField, $model, $params['joins'] ?? []);
            return;
        }

        // Regular field validation using centralized method
        $this->validateFieldAccess($orderField, $model, $params['joins'] ?? []);

        if (isset($order['direction'])) {
            $direction = strtoupper($order['direction']);
            if (!in_array($direction, ['ASC', 'DESC'])) {
                throw new \InvalidArgumentException("ORDER BY direction must be ASC or DESC, got '{$order['direction']}'");
            }
        }
    }

    /**
     * Validate LIMIT parameter
     * 
     * @param int $limit The limit value
     * @return void
     * 
     * @throws \InvalidArgumentException If limit is invalid
     */
    private function validateLimit(int $limit): void
    {
        if ($limit < 1) {
            throw new \InvalidArgumentException('LIMIT must be greater than 0');
        }

        $maxLimit = $this->config['security']['max_limit'] ?? 1000;
        if ($limit > $maxLimit) {
            throw new \InvalidArgumentException("LIMIT cannot exceed {$maxLimit}");
        }
    }

    /**
     * Validate OFFSET parameter
     * 
     * @param int $offset The offset value
     * @return void
     * 
     * @throws \InvalidArgumentException If offset is invalid
     */
    private function validateOffset(int $offset): void
    {
        if ($offset < 0) {
            throw new \InvalidArgumentException('OFFSET must be 0 or greater');
        }

        $maxOffset = $this->config['security']['max_offset'] ?? 10000;
        if ($offset > $maxOffset) {
            throw new \InvalidArgumentException("OFFSET cannot exceed {$maxOffset}");
        }
    }

    /**
     * Validate aggregate functions
     * 
     * @param array<int, array<string, mixed>> $aggregates Array of aggregate specifications
     * @param string $model Model name for field validation
     * @param array<int, array<string, mixed>> $joins Array of join specifications
     * @return void
     * 
     * @throws \InvalidArgumentException If aggregates are invalid
     */
    private function validateAggregates(array $aggregates, string $model, array $joins = []): void
    {
        $allowedAggregates = $this->config['security']['allowed_aggregates'] ?? ['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'];
        $modelConfig = $this->getModelConfig($model);

        foreach ($aggregates as $aggregate) {
            if (!isset($aggregate['function'])) {
                throw new \InvalidArgumentException('Aggregate function is required');
            }

            $function = strtoupper($aggregate['function']);
            if (!in_array($function, $allowedAggregates)) {
                throw new \InvalidArgumentException("Aggregate function '{$function}' is not allowed");
            }

            if (!isset($aggregate['field'])) {
                throw new \InvalidArgumentException('Aggregate field is required');
            }

            // Allow * for COUNT(*), otherwise validate field
            if ($aggregate['field'] !== '*') {
                $this->validateFieldAccess($aggregate['field'], $model, $joins);
            }
        }
    }

    /**
     * Validate GROUP BY fields
     * 
     * @param array<int, string> $groupByFields Array of field names to group by
     * @param string $model Model name for field validation
     * @param array<int, array<string, mixed>> $joins Array of join specifications
     * @return void
     * 
     * @throws \InvalidArgumentException If group by fields are invalid
     */
    private function validateGroupBy(array $groupByFields, string $model, array $joins = []): void
    {
        $maxGroupByFields = $this->config['security']['max_group_by_fields'] ?? 5;

        if (count($groupByFields) > $maxGroupByFields) {
            throw new \InvalidArgumentException("Cannot group by more than {$maxGroupByFields} fields");
        }

        foreach ($groupByFields as $field) {
            $this->validateFieldAccess($field, $model, $joins);
        }
    }

    /**
     * Validate field access with support for qualified names (table.field) and date functions
     * 
     * @param string $field Field name (can be qualified like "table.field" or a date function)
     * @param string $model Base model name
     * @param array<int, array<string, mixed>> $joins Array of join specifications
     * @return void
     * 
     * @throws \InvalidArgumentException If field is not allowed
     */
    private function validateFieldAccess(string $field, string $model, array $joins = []): void
    {
        $modelConfig = $this->getModelConfig($model);

        // Strip aliases first (e.g., "created_at as date" => "created_at")
        $field = preg_replace('/\s+as\s+\w+$/i', '', trim($field));

        // Check for SQL date functions - extract the actual field name
        $actualField = $this->extractFieldFromFunction($field);

        // If a function was detected, validate the extracted field instead
        if ($actualField !== $field) {
            $this->validateFieldAccess($actualField, $model, $joins);
            return;
        }

        // Handle qualified field names (table.field)
        if (str_contains($field, '.')) {
            [$table, $fieldName] = explode('.', $field, 2);

            // Build map of available models (base + joined)
            $baseTable = $modelConfig['table'];
            $availableModels = [$baseTable => $model];

            foreach ($joins as $join) {
                $joinTable = $this->getModelConfig($join['table'])['table'];
                $availableModels[$joinTable] = $join['table'];
            }

            // Validate table is in available models
            if (!isset($availableModels[$table])) {
                throw new \InvalidArgumentException("Table '{$table}' in field '{$field}' is not available in this query");
            }

            // Validate field against the specific model
            $fieldModel = $availableModels[$table];
            $fieldModelConfig = $this->getModelConfig($fieldModel);

            if (!in_array($fieldName, $fieldModelConfig['allowed_fields'])) {
                throw new \InvalidArgumentException("Field '{$fieldName}' is not allowed for model '{$fieldModel}'");
            }
        } else {
            // Unqualified field name - validate against base model
            if (!in_array($field, $modelConfig['allowed_fields'])) {
                throw new \InvalidArgumentException("Field '{$field}' is not allowed for model '{$model}'");
            }
        }
    }

    /**
     * Check if a field expression contains SQL functions
     * 
     * @param string $field Field expression
     * @return bool True if contains SQL function
     */
    private function containsSqlFunction(string $field): bool
    {
        // Check for common SQL functions
        return preg_match('/\b(?:DATE_TRUNC|YEAR|MONTH|DAY|HOUR|MINUTE|SECOND|DATE_FORMAT|DATE|COUNT|SUM|AVG|MIN|MAX)\s*\(/i', $field) === 1;
    }

    /**
     * Safely parse and reconstruct SQL function expression to prevent injection
     * 
     * SECURITY: This method validates and reconstructs SQL function expressions from user input
     * to prevent SQL injection. It only allows a strict allowlist of functions with validated
     * arguments. All field identifiers are properly wrapped using the query grammar.
     * 
     * @param string $expression User-provided expression (e.g., "YEAR(created_at)")
     * @param string $model Model name for field validation
     * @param array<int, array<string, mixed>> $joins Join specifications for field validation
     * @return \Illuminate\Database\Query\Expression Safe DB::raw() expression
     * 
     * @throws \InvalidArgumentException If expression is invalid or contains injection attempt
     * 
     * @security This prevents SQL injection by:
     *           - Parsing with strict anchored regex patterns
     *           - Validating extracted fields against whitelists
     *           - Reconstructing expressions with properly wrapped identifiers
     *           - Rejecting any trailing content or malformed expressions
     */
    private function buildSafeFunctionExpression(string $expression, string $model, array $joins = [])
    {
        $expression = trim($expression);
        $grammar = DB::connection()->getQueryGrammar();

        // Strict patterns that must match the ENTIRE expression (anchored with ^ and $)
        $patterns = [
            // PostgreSQL: DATE_TRUNC('granularity', field)
            '/^DATE_TRUNC\s*\(\s*\'(year|quarter|month|week|day|hour|minute|second)\'\s*,\s*([A-Za-z0-9_.]+)\s*\)$/i' => function ($matches) use ($grammar, $model, $joins) {
                $granularity = strtolower($matches[1]);
                $field = $matches[2];
                $this->validateFieldAccess($field, $model, $joins);
                $wrappedField = $grammar->wrap($field);
                return DB::raw("DATE_TRUNC('{$granularity}', {$wrappedField})");
            },

            // MySQL/PostgreSQL: YEAR/MONTH/DAY/HOUR/MINUTE/SECOND(field)
            '/^(YEAR|MONTH|DAY|HOUR|MINUTE|SECOND)\s*\(\s*([A-Za-z0-9_.]+)\s*\)$/i' => function ($matches) use ($grammar, $model, $joins) {
                $function = strtoupper($matches[1]);
                $field = $matches[2];
                $this->validateFieldAccess($field, $model, $joins);
                $wrappedField = $grammar->wrap($field);
                return DB::raw("{$function}({$wrappedField})");
            },

            // MySQL: DATE_FORMAT(field, 'format')
            '/^DATE_FORMAT\s*\(\s*([A-Za-z0-9_.]+)\s*,\s*\'([%A-Za-z0-9_ :-]+)\'\s*\)$/i' => function ($matches) use ($grammar, $model, $joins) {
                $field = $matches[1];
                $format = $matches[2];
                // Validate format string contains only safe characters
                if (!preg_match('/^[%A-Za-z0-9_ :-]+$/', $format)) {
                    throw new \InvalidArgumentException("Invalid DATE_FORMAT format string: {$format}");
                }
                $this->validateFieldAccess($field, $model, $joins);
                $wrappedField = $grammar->wrap($field);
                return DB::raw("DATE_FORMAT({$wrappedField}, '{$format}')");
            },

            // MySQL/PostgreSQL: DATE(field)
            '/^DATE\s*\(\s*([A-Za-z0-9_.]+)\s*\)$/i' => function ($matches) use ($grammar, $model, $joins) {
                $field = $matches[1];
                $this->validateFieldAccess($field, $model, $joins);
                $wrappedField = $grammar->wrap($field);
                return DB::raw("DATE({$wrappedField})");
            },
        ];

        // Try each pattern
        foreach ($patterns as $pattern => $builder) {
            if (preg_match($pattern, $expression, $matches)) {
                return $builder($matches);
            }
        }

        // No pattern matched - reject the expression
        throw new \InvalidArgumentException(
            "Invalid or unsupported SQL function expression: '{$expression}'. " .
            "Supported functions: DATE_TRUNC, YEAR, MONTH, DAY, HOUR, MINUTE, SECOND, DATE_FORMAT, DATE"
        );
    }

    /**
     * Sanitize and validate an aggregate alias
     * 
     * SECURITY: Prevents SQL injection through aggregate aliases by ensuring they contain
     * only safe characters and match valid identifier patterns.
     * 
     * @param string $alias User-provided or generated alias
     * @return string Sanitized alias
     * 
     * @throws \InvalidArgumentException If alias cannot be sanitized
     */
    private function sanitizeAlias(string $alias): string
    {
        // Replace unsafe characters with underscores
        $alias = preg_replace('/[^A-Za-z0-9_]/', '_', $alias);

        // Ensure it starts with letter or underscore
        if (!preg_match('/^[A-Za-z_]/', $alias)) {
            $alias = '_' . $alias;
        }

        // Final validation
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            throw new \InvalidArgumentException("Invalid alias generated: '{$alias}'");
        }

        return $alias;
    }

    /**
     * Generate a safe default alias for an aggregate function
     * 
     * @param string $function Aggregate function name (COUNT, SUM, etc.)
     * @param string $field Field name or '*'
     * @return string Safe alias
     */
    private function generateSafeAlias(string $function, string $field): string
    {
        $function = strtolower($function);

        if ($field === '*') {
            return $this->sanitizeAlias($function . '_all');
        }

        // Replace dots and special chars with underscores
        $fieldPart = str_replace('.', '_', $field);
        $alias = $function . '_' . $fieldPart;

        return $this->sanitizeAlias($alias);
    }

    /**
     * Extract field name from SQL date function
     * 
     * Supports: DATE_TRUNC(), YEAR(), MONTH(), DAY(), DATE_FORMAT(), etc.
     * 
     * @param string $field Field expression (may contain SQL function)
     * @return string Extracted field name or original if no function detected
     */
    private function extractFieldFromFunction(string $field): string
    {
        // Common date functions pattern: FUNCTION_NAME('arg', field_name) or FUNCTION_NAME(field_name)
        $patterns = [
            "/DATE_TRUNC\s*\(\s*'[^']+'\s*,\s*([a-zA-Z0-9_.]+)\s*\)/i",  // DATE_TRUNC('month', created_at)
            "/(?:YEAR|MONTH|DAY|HOUR|MINUTE|SECOND)\s*\(\s*([a-zA-Z0-9_.]+)\s*\)/i",  // YEAR(created_at)
            "/DATE_FORMAT\s*\(\s*([a-zA-Z0-9_.]+)\s*,\s*'[^']+'\s*\)/i",  // DATE_FORMAT(created_at, '%Y-%m')
            "/DATE\s*\(\s*([a-zA-Z0-9_.]+)\s*\)/i",  // DATE(created_at)
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $field, $matches)) {
                return $matches[1];  // Return the extracted field name
            }
        }

        return $field;  // No function detected, return as-is
    }

    /**
     * Validate JOIN clauses
     * 
     * @param array<int, array<string, mixed>> $joins Array of join specifications
     * @param string $baseModel Base model name
     * @return void
     * 
     * @throws \InvalidArgumentException If joins are invalid
     */
    private function validateJoins(array $joins, string $baseModel): void
    {
        // SECURITY: Cross joins removed - they can create Cartesian products and bypass performance controls
        $allowedJoinTypes = ['inner', 'left', 'right'];
        $maxJoins = $this->config['security']['max_joins'] ?? 3;

        if (count($joins) > $maxJoins) {
            throw new \InvalidArgumentException("Cannot have more than {$maxJoins} joins");
        }

        foreach ($joins as $join) {
            // Validate join type
            $joinType = strtolower($join['type'] ?? 'inner');
            if (!in_array($joinType, $allowedJoinTypes)) {
                throw new \InvalidArgumentException("Join type '{$joinType}' is not allowed");
            }

            // Validate joined table is whitelisted
            if (!isset($join['table'])) {
                throw new \InvalidArgumentException('Join table is required');
            }

            $joinModel = $join['table'];
            if (!isset($this->config['whitelisted_models'][$joinModel])) {
                throw new \InvalidArgumentException("Join table '{$joinModel}' is not whitelisted");
            }

            // Validate join fields
            if (!isset($join['first']) || !isset($join['second'])) {
                throw new \InvalidArgumentException('Join requires both first and second fields');
            }

            // Validate field references (table.field format)
            $this->validateJoinField($join['first'], $baseModel, $joinModel);
            $this->validateJoinField($join['second'], $baseModel, $joinModel);

            // Validate operator if specified
            if (isset($join['operator']) && $join['operator'] !== '=') {
                throw new \InvalidArgumentException('Only "=" operator is allowed for joins');
            }
        }
    }

    /**
     * Validate a join field reference
     * 
     * @param string $field Field reference (e.g., "users.id")
     * @param string $baseModel Base model name
     * @param string $joinModel Join model name
     * @return void
     * 
     * @throws \InvalidArgumentException If field is invalid
     */
    private function validateJoinField(string $field, string $baseModel, string $joinModel): void
    {
        // Field must be in format table.field
        if (!str_contains($field, '.')) {
            throw new \InvalidArgumentException("Join field must be in format 'table.field': '{$field}'");
        }

        [$table, $fieldName] = explode('.', $field, 2);

        // Validate table is either base model or join model
        if (
            $table !== $this->getModelConfig($baseModel)['table'] &&
            $table !== $this->getModelConfig($joinModel)['table']
        ) {
            throw new \InvalidArgumentException("Join field table '{$table}' must be either base or joined table");
        }

        // Validate field exists in the model's allowed fields
        $modelToCheck = ($table === $this->getModelConfig($baseModel)['table']) ? $baseModel : $joinModel;
        $modelConfig = $this->getModelConfig($modelToCheck);

        if (!in_array($fieldName, $modelConfig['allowed_fields'])) {
            throw new \InvalidArgumentException("Field '{$fieldName}' is not allowed for model '{$modelToCheck}'");
        }
    }

    private function getModelConfig(string $model): array
    {
        return $this->config['whitelisted_models'][$model];
    }

    /**
     * Build a secure database query from validated parameters
     * 
     * Constructs a Laravel Query Builder instance with all security measures applied:
     * - Field selection based on whitelist
     * - WHERE conditions with operator validation
     * - ORDER BY with direction control
     * - LIMIT and OFFSET for pagination
     * 
     * @param array<string, mixed> $params Validated query parameters
     * @param array<string, mixed> $modelConfig Model configuration from whitelist
     * @return Builder Configured query builder ready for execution
     * 
     * @throws \InvalidArgumentException If query building fails
     * 
     * @security Respects field whitelists and applies WHERE conditions securely
     */
    private function buildQuery(array $params, array $modelConfig)
    {
        $query = DB::table($modelConfig['table']);

        // Apply joins first if specified
        if (isset($params['joins']) && !empty($params['joins'])) {
            foreach ($params['joins'] as $join) {
                $this->applyJoin($query, $join);
            }
        }

        // Handle aggregate queries
        if (isset($params['aggregate']) && !empty($params['aggregate'])) {
            $selectParts = [];
            $hasJoins = isset($params['joins']) && !empty($params['joins']);
            $baseTable = $modelConfig['table'];

            foreach ($params['aggregate'] as $agg) {
                $function = strtoupper($agg['function']);
                $field = $agg['field'];

                // SECURITY: Sanitize alias to prevent SQL injection
                $alias = isset($agg['alias'])
                    ? $this->sanitizeAlias($agg['alias'])
                    : $this->generateSafeAlias($function, $field);

                // Build the aggregate expression with safe alias
                if ($field === '*') {
                    $selectParts[] = DB::raw("{$function}(*) as {$alias}");
                } else {
                    // SECURITY: Qualify field with table name when JOINs exist to prevent ambiguous column errors
                    if ($hasJoins && !str_contains($field, '.')) {
                        $field = $baseTable . '.' . $field;
                    }
                    
                    // Field validation already done in validateAggregates
                    $grammar = DB::connection()->getQueryGrammar();
                    $wrappedField = $grammar->wrap($field);
                    $selectParts[] = DB::raw("{$function}({$wrappedField}) as {$alias}");
                }
            }

            // Collect all non-aggregate fields for GROUP BY
            $allGroupFields = [];

            // Convert group_by fields to DB::raw if they contain SQL functions
            if (isset($params['group_by'])) {
                foreach ($params['group_by'] as $groupField) {
                    if ($this->containsSqlFunction($groupField)) {
                        $allGroupFields[] = DB::raw($groupField);
                    } else {
                        $allGroupFields[] = $groupField;
                    }
                }
            }

            // Add SELECT fields if specified (for descriptive columns like names)
            if (isset($params['select']) && !empty($params['select'])) {
                foreach ($params['select'] as $field) {
                    // Use DB::raw for SQL functions, regular select for plain fields
                    if ($this->containsSqlFunction($field)) {
                        $selectParts[] = DB::raw($field);
                    } else {
                        $selectParts[] = $field;
                    }

                    // Don't add aliased expressions to GROUP BY (they're already in group_by)
                    // Only add if it's not already in GROUP BY
                    $fieldWithoutAlias = preg_replace('/\s+as\s+\w+$/i', '', trim($field));
                    $isInGroupBy = false;
                    foreach ($params['group_by'] ?? [] as $gf) {
                        if ($gf === $field || $gf === $fieldWithoutAlias) {
                            $isInGroupBy = true;
                            break;
                        }
                    }

                    if (!$isInGroupBy) {
                        if ($this->containsSqlFunction($fieldWithoutAlias)) {
                            $allGroupFields[] = DB::raw($fieldWithoutAlias);
                        } else {
                            $allGroupFields[] = $fieldWithoutAlias;
                        }
                    }
                }
            }

            // Apply GROUP BY with all non-aggregate fields
            if (!empty($allGroupFields)) {
                $query->groupBy($allGroupFields);
            }

            $query->select($selectParts);
        } else {
            // Apply field selection (default to allowed fields if none specified)
            if (isset($params['select']) && !empty($params['select'])) {
                $query->select($params['select']);
            } else {
                // Select all allowed fields by default
                $query->select($modelConfig['allowed_fields']);
            }
        }

        if (isset($params['where']) && is_array($params['where'])) {
            $hasJoins = isset($params['joins']) && !empty($params['joins']);
            $baseTable = $modelConfig['table'];
            
            foreach ($params['where'] as $condition) {
                $this->applyWhereCondition($query, $condition, $hasJoins, $baseTable);
            }
        }

        // Apply ORDER BY only if valid
        if (isset($params['order'])) {
            // Skip ORDER BY for simple aggregates without GROUP BY
            // MySQL error: "Mixing of GROUP columns with no GROUP columns is illegal if there is no GROUP BY"
            $hasAggregate = isset($params['aggregate']) && !empty($params['aggregate']);
            $hasGroupBy = isset($params['group_by']) && !empty($params['group_by']);

            if (!$hasAggregate || $hasGroupBy) {
                // Safe to apply ORDER BY:
                // - Non-aggregate queries (regular SELECT)
                // - Aggregate queries WITH GROUP BY
                $direction = strtoupper($params['order']['direction'] ?? 'ASC');
                $query->orderBy($params['order']['field'], $direction);
            }
            // Skip ORDER BY for simple aggregates (COUNT without GROUP BY)
        }

        // Apply offset and limit
        // For grouped aggregates, limit controls how many groups to return
        // For non-grouped aggregates, typically return single row (but still respect limit)
        if (isset($params['offset'])) {
            $query->offset($params['offset']);
        }

        // Apply limit
        if (isset($params['limit'])) {
            $query->limit($params['limit']);
        } elseif (!isset($params['aggregate'])) {
            // Only apply default limit for non-aggregate queries
            $limit = $this->config['security']['default_limit'] ?? 100;
            $query->limit($limit);
        }

        return $query;
    }

    private function applyWhereCondition($query, array $condition, bool $hasJoins = false, string $baseTable = ''): void
    {
        $field = $condition['field'];
        $operator = $condition['operator'];
        $value = $condition['value'] ?? null;

        // SECURITY: Qualify field with table name when JOINs exist to prevent ambiguous column errors
        if ($hasJoins && !str_contains($field, '.')) {
            $field = $baseTable . '.' . $field;
        }

        switch ($operator) {
            case '=':
            case '!=':
            case '>':
            case '>=':
            case '<':
            case '<=':
                $query->where($field, $operator, $value);
                break;

            case 'IN':
                $values = is_array($value) ? $value : explode(',', $value);
                $query->whereIn($field, $values);
                break;

            case 'BETWEEN':
                $values = is_array($value) ? $value : explode(',', $value);
                if (count($values) >= 2) {
                    // Keep numeric values as-is, only trim strings
                    $val1 = is_numeric($values[0]) ? $values[0] : trim((string) $values[0]);
                    $val2 = is_numeric($values[1]) ? $values[1] : trim((string) $values[1]);
                    $query->whereBetween($field, [$val1, $val2]);
                }
                break;

            case 'LIKE':
                $query->where($field, 'LIKE', "%{$value}%");
                break;

            case 'STARTS_WITH':
                $query->where($field, 'LIKE', "{$value}%");
                break;

            case 'ENDS_WITH':
                $query->where($field, 'LIKE', "%{$value}");
                break;

            case 'IS_NULL':
                $query->whereNull($field);
                break;

            case 'IS_NOT_NULL':
                $query->whereNotNull($field);
                break;
        }
    }

    /**
     * Apply JOIN clause to query
     * 
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param array<string, mixed> $join Join specification
     * @return void
     */
    private function applyJoin($query, array $join): void
    {
        $joinModel = $join['table'];
        $joinConfig = $this->getModelConfig($joinModel);
        $joinTable = $joinConfig['table'];
        $joinType = strtolower($join['type'] ?? 'inner');
        $first = $join['first'];
        $operator = $join['operator'] ?? '=';
        $second = $join['second'];

        // Apply the appropriate join type
        switch ($joinType) {
            case 'inner':
                $query->join($joinTable, $first, $operator, $second);
                break;
            case 'left':
                $query->leftJoin($joinTable, $first, $operator, $second);
                break;
            case 'right':
                $query->rightJoin($joinTable, $first, $operator, $second);
                break;
            // SECURITY: Cross joins disabled - use config flag if needed
        }
    }

    /**
     * Apply PII masking to query results
     * 
     * Protects sensitive personally identifiable information by applying
     * configurable masking patterns to designated fields. Common patterns
     * include email masking (preserving domain) and phone number masking
     * (preserving last 4 digits).
     * 
     * @param array<int, array<string, mixed>> $results Raw query results
     * @param array<string, mixed> $modelConfig Model configuration including PII field mappings
     * @return array<int, array<string, mixed>> Results with PII fields masked
     * 
     * @security Protects sensitive data while maintaining data utility for analysis
     * 
     * Examples:
     * - Email: john.doe@example.com → jo***@example.com
     * - Phone: +1234567890 → ******7890
     */
    private function applyPIIMasking(array $results, array $modelConfig): array
    {
        if (!$this->config['pii_masking']['enabled'] || empty($modelConfig['pii_fields'])) {
            return $results;
        }

        $maskingPatterns = $this->config['pii_masking']['patterns'];

        foreach ($results as &$row) {
            foreach ($modelConfig['pii_fields'] as $field => $type) {
                if (isset($row[$field]) && isset($maskingPatterns[$type])) {
                    $row[$field] = $maskingPatterns[$type]($row[$field]);
                }
            }
        }

        return $results;
    }

    /**
     * Format query results into unified response structure
     * 
     * Creates a comprehensive response containing all required elements:
     * answer, data_preview, highlights, context, annotations, warnings, and technical metadata.
     * This unified format ensures consistent API responses across all query types.
     * 
     * @param array<int, array<string, mixed>> $results Query results with PII masking applied
     * @param array<string, mixed> $params Original query parameters
     * @param array<string, mixed> $modelConfig Model configuration
     * @param float $startTime Query start timestamp for performance calculation
     * @param string $auditId Unique audit identifier for tracing
     * @return array<string, mixed> Unified response structure
     * 
     * @apiResponse Unified Response Format
     * @apiSuccess {string} answer Human-readable summary of results
     * @apiSuccess {array} data_preview Preview rows (limited to max_preview_rows)
     * @apiSuccess {array} highlights Key query conditions and filters
     * @apiSuccess {string} context Query execution context
     * @apiSuccess {array} annotations Security and PII metadata
     * @apiSuccess {array} warnings Performance and usage warnings
     * @apiSuccess {object} tech Technical metrics and audit information
     */
    private function formatResponse(array $results, array $params, array $modelConfig, float $startTime, string $auditId): array
    {
        $rowCount = count($results);
        $maxPreviewRows = $this->config['response']['max_preview_rows'];
        $truncated = $rowCount > $maxPreviewRows;
        $preview = array_slice($results, 0, $maxPreviewRows);

        $answer = $this->generateAnswerSummary($results, $params, $modelConfig);
        $highlights = $this->generateHighlights($results, $params, $modelConfig);
        $context = $this->generateContext($params, $modelConfig);
        $warnings = $this->generateWarnings($results, $params, $modelConfig);

        return [
            'answer' => $answer,
            'data_preview' => $preview,
            'highlights' => $highlights,
            'context' => $context,
            'annotations' => $this->generateAnnotations($modelConfig),
            'warnings' => $warnings,
            'tech' => [
                'row_count' => $rowCount,
                'truncated' => $truncated,
                'exec_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'audit_id' => $auditId,
                'schema_version' => '1.0'
            ]
        ];
    }

    private function generateAnswerSummary(array $results, array $params, array $modelConfig): string
    {
        $count = count($results);
        $model = $params['model'];

        if ($count === 0) {
            return "No records found in {$model} matching the specified criteria.";
        }

        // Handle aggregate queries
        if (isset($params['aggregate']) && !empty($params['aggregate'])) {
            // If grouped, show top result details for better UX
            if (isset($params['group_by']) && !empty($params['group_by']) && $count > 0) {
                $firstRow = $results[0];
                $aggregateParts = [];

                // Build description of the top result
                foreach ($params['aggregate'] as $agg) {
                    $alias = $agg['alias'] ?? strtolower($agg['function']) . '_' . $agg['field'];
                    $value = $firstRow[$alias] ?? 'N/A';

                    switch ($agg['function']) {
                        case 'COUNT':
                            $aggregateParts[] = "{$value} " . ($value == 1 ? 'time' : 'times');
                            break;
                        case 'SUM':
                            $aggregateParts[] = "total: {$value}";
                            break;
                        case 'AVG':
                            $aggregateParts[] = "average: {$value}";
                            break;
                        case 'MIN':
                            $aggregateParts[] = "min: {$value}";
                            break;
                        case 'MAX':
                            $aggregateParts[] = "max: {$value}";
                            break;
                    }
                }

                // Include identifying fields from the top result
                $identifiers = [];
                foreach ($params['group_by'] as $groupField) {
                    // Strip table prefix if present
                    $displayField = str_contains($groupField, '.') ? explode('.', $groupField)[1] : $groupField;
                    if (isset($firstRow[$displayField])) {
                        $identifiers[] = "{$displayField}: {$firstRow[$displayField]}";
                    } elseif (isset($firstRow[$groupField])) {
                        $identifiers[] = "{$displayField}: {$firstRow[$groupField]}";
                    }
                }

                // Include non-group-by SELECT fields for context (like product name)
                if (isset($params['select'])) {
                    foreach ($params['select'] as $selectField) {
                        $displayField = str_contains($selectField, '.') ? explode('.', $selectField)[1] : $selectField;
                        if (!in_array($selectField, $params['group_by']) && !in_array($displayField, $params['group_by'])) {
                            if (isset($firstRow[$displayField])) {
                                $identifiers[] = "{$displayField}: {$firstRow[$displayField]}";
                            } elseif (isset($firstRow[$selectField])) {
                                $identifiers[] = "{$displayField}: {$firstRow[$selectField]}";
                            }
                        }
                    }
                }

                $summary = "Top result: " . implode(', ', $identifiers);
                $summary .= " (" . implode(', ', $aggregateParts) . ")";

                if ($count > 1) {
                    $summary .= ". Found {$count} total groups.";
                }

                return $summary;
            }

            // Non-grouped aggregate
            $aggregateParts = [];
            foreach ($params['aggregate'] as $agg) {
                $alias = $agg['alias'] ?? strtolower($agg['function']) . '_' . $agg['field'];
                $value = $results[0][$alias] ?? 'N/A';

                switch ($agg['function']) {
                    case 'COUNT':
                        $aggregateParts[] = "{$value} " . ($value == 1 ? 'record' : 'records');
                        break;
                    case 'SUM':
                        $aggregateParts[] = "total of {$value}";
                        break;
                    case 'AVG':
                        $aggregateParts[] = "average of {$value}";
                        break;
                    case 'MIN':
                        $aggregateParts[] = "minimum of {$value}";
                        break;
                    case 'MAX':
                        $aggregateParts[] = "maximum of {$value}";
                        break;
                }
            }

            return "Query result: " . implode(', ', $aggregateParts) . " in {$model}.";
        }

        // Handle regular SELECT queries
        $summary = "Found {$count} record" . ($count === 1 ? '' : 's') . " in {$model}";

        if (isset($params['where']) && !empty($params['where'])) {
            $conditions = [];
            foreach ($params['where'] as $condition) {
                $value = $condition['value'] ?? '';

                // Convert array values to readable format (for IN and BETWEEN operators)
                if (is_array($value)) {
                    $value = '[' . implode(', ', $value) . ']';
                } else {
                    // Mask PII values in the summary text (only for non-array values)
                    if (isset($modelConfig['pii_fields'][$condition['field']])) {
                        $type = $modelConfig['pii_fields'][$condition['field']];
                        $value = $this->piiMaskingService->maskValue((string) $value, $type);
                    }
                }

                $conditions[] = "{$condition['field']} {$condition['operator']} {$value}";
            }
            $summary .= " where " . implode(' and ', $conditions);
        }

        if (isset($params['order'])) {
            $summary .= ", ordered by {$params['order']['field']} {$params['order']['direction']}";
        }

        return $summary . ".";
    }

    private function generateHighlights(array $results, array $params, array $modelConfig): array
    {
        $highlights = [];
        $maxHighlights = $this->config['response']['max_highlights'];

        if (empty($results)) {
            return $highlights;
        }

        if (isset($params['where'])) {
            foreach ($params['where'] as $condition) {
                if (count($highlights) >= $maxHighlights)
                    break;

                $value = $condition['value'] ?? null;

                // Mask PII values in highlights (only for non-array values)
                if ($value !== null && !is_array($value) && isset($modelConfig['pii_fields'][$condition['field']])) {
                    $type = $modelConfig['pii_fields'][$condition['field']];
                    $value = $this->piiMaskingService->maskValue((string) $value, $type);
                }

                $highlights[] = [
                    'field' => $condition['field'],
                    'condition' => $condition['operator'],
                    'value' => $value
                ];
            }
        }

        return $highlights;
    }

    private function generateContext(array $params, array $modelConfig): string
    {
        $context = "Query executed on {$modelConfig['table']} table";

        if (isset($params['select'])) {
            $context .= " selecting fields: " . implode(', ', $params['select']);
        } else {
            $context .= " selecting all allowed fields";
        }

        return $context;
    }

    private function generateAnnotations(array $modelConfig): array
    {
        $annotations = [];

        if (!empty($modelConfig['pii_fields'])) {
            $annotations[] = [
                'type' => 'pii_masking',
                'message' => 'PII fields have been masked for privacy protection',
                'fields' => array_keys($modelConfig['pii_fields'])
            ];
        }

        $annotations[] = [
            'type' => 'security',
            'message' => 'Query executed with field whitelisting and security controls'
        ];

        return $annotations;
    }

    private function generateWarnings(array $results, array $params, array $modelConfig): array
    {
        $warnings = [];

        if (count($results) >= ($params['limit'] ?? 100)) {
            $warnings[] = [
                'type' => 'result_truncated',
                'message' => 'Results may be truncated due to limit. Consider adjusting your query.'
            ];
        }

        if (!isset($params['order'])) {
            $warnings[] = [
                'type' => 'no_ordering',
                'message' => 'Results are not ordered. Consider adding an ORDER BY clause for consistent results.'
            ];
        }

        return $warnings;
    }

    private function formatErrorResponse(\Exception $e, float $execTime, string $auditId): array
    {
        return [
            'answer' => 'Query failed: ' . $e->getMessage(),
            'data_preview' => [],
            'highlights' => [],
            'context' => 'Error occurred during query execution',
            'annotations' => [
                [
                    'type' => 'error',
                    'message' => 'Query execution failed due to validation or security constraints'
                ]
            ],
            'warnings' => [
                [
                    'type' => 'execution_failed',
                    'message' => $e->getMessage()
                ]
            ],
            'tech' => [
                'row_count' => 0,
                'truncated' => false,
                'exec_ms' => $execTime,
                'audit_id' => $auditId,
                'schema_version' => '1.0'
            ]
        ];
    }

    private function sanitizeParamsForLog(array $params): array
    {
        $sanitized = $params;

        if (isset($sanitized['where'])) {
            foreach ($sanitized['where'] as &$condition) {
                if (isset($condition['value']) && is_string($condition['value'])) {
                    if (filter_var($condition['value'], FILTER_VALIDATE_EMAIL)) {
                        $condition['value'] = '[EMAIL_REDACTED]';
                    } elseif (preg_match('/\b\d{10,}\b/', $condition['value'])) {
                        $condition['value'] = '[PHONE_REDACTED]';
                    }
                }
            }
        }

        return $sanitized;
    }
}
