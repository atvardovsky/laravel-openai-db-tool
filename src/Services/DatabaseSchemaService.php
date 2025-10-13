<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Database Schema Documentation Service
 * 
 * Manages database schema documentation for AI model consumption.
 * Exports structured schema information to OpenAI file storage to enable
 * the AI to understand table structures, field meanings, and relationships.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Services
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @api
 * @group Schema Documentation
 * 
 * Features:
 * - Model and field descriptions for AI context
 * - Relationship mapping between tables
 * - Business logic documentation
 * - Query examples and use cases
 * - Export to OpenAI file storage for AI search
 */
class DatabaseSchemaService
{
    /**
     * Configuration array
     * 
     * @var array<string, mixed>
     */
    private array $config;

    /**
     * Initialize schema service
     * 
     * @param array<string, mixed> $config Database tool configuration
     */
    public function __construct(array $config = [])
    {
        $this->config = $config ?: config('db_tool', []);
    }

    /**
     * Generate comprehensive schema documentation
     * 
     * Creates structured documentation including model descriptions,
     * field definitions, relationships, and usage examples for AI consumption.
     * 
     * @return array<string, mixed> Complete schema documentation
     * 
     * @api
     */
    public function generateSchemaDocumentation(): array
    {
        $models = $this->config['whitelisted_models'] ?? [];
        $documentation = [
            'metadata' => [
                'generated_at' => now()->toISOString(),
                'version' => '1.0',
                'description' => 'Database schema documentation for AI query generation',
                'total_models' => count($models)
            ],
            'models' => [],
            'relationships' => $this->extractRelationships($models),
            'query_examples' => $this->generateQueryExamples($models),
            'business_context' => $this->generateBusinessContext($models)
        ];

        foreach ($models as $modelName => $modelConfig) {
            $documentation['models'][$modelName] = $this->generateModelDocumentation($modelName, $modelConfig);
        }

        return $documentation;
    }

    /**
     * Generate documentation for a single model
     * 
     * @param string $modelName Model identifier
     * @param array<string, mixed> $modelConfig Model configuration
     * @return array<string, mixed> Model documentation
     */
    private function generateModelDocumentation(string $modelName, array $modelConfig): array
    {
        return [
            'name' => $modelName,
            'table' => $modelConfig['table'],
            'description' => $modelConfig['description'] ?? "Data table for {$modelName}",
            'business_purpose' => $modelConfig['business_purpose'] ?? "Manages {$modelName} information",
            'date_field' => $modelConfig['date_field'] ?? null,
            'fields' => $this->generateFieldDocumentation($modelConfig),
            'indexes' => $modelConfig['indexes'] ?? [],
            'constraints' => $modelConfig['constraints'] ?? [],
            'typical_queries' => $modelConfig['typical_queries'] ?? [],
            'data_sensitivity' => $this->analyzeDataSensitivity($modelConfig),
            'access_patterns' => $modelConfig['access_patterns'] ?? []
        ];
    }

    /**
     * Generate field documentation with descriptions and types
     * 
     * @param array<string, mixed> $modelConfig Model configuration
     * @return array<string, mixed> Field documentation
     */
    private function generateFieldDocumentation(array $modelConfig): array
    {
        $fields = [];
        $allowedFields = $modelConfig['allowed_fields'] ?? [];
        $fieldDescriptions = $modelConfig['field_descriptions'] ?? [];
        $fieldTypes = $modelConfig['field_types'] ?? [];
        $piiFields = $modelConfig['pii_fields'] ?? [];

        foreach ($allowedFields as $field) {
            $fields[$field] = [
                'name' => $field,
                'description' => $fieldDescriptions[$field] ?? $this->generateFieldDescription($field),
                'type' => $fieldTypes[$field] ?? 'string',
                'is_pii' => isset($piiFields[$field]),
                'pii_type' => $piiFields[$field] ?? null,
                'searchable' => in_array($field, $modelConfig['searchable_fields'] ?? []),
                'sortable' => in_array($field, $modelConfig['sortable_fields'] ?? []),
                'filterable' => true, // All allowed fields are filterable
                'required_for_reports' => in_array($field, $modelConfig['report_fields'] ?? []),
                'business_meaning' => $fieldDescriptions[$field] ?? null
            ];
        }

        return $fields;
    }

    /**
     * Extract relationships between models
     * 
     * @param array<string, mixed> $models All model configurations
     * @return array<string, mixed> Relationship mappings
     */
    private function extractRelationships(array $models): array
    {
        $relationships = [];

        foreach ($models as $modelName => $modelConfig) {
            if (isset($modelConfig['relationships'])) {
                $relationships[$modelName] = $modelConfig['relationships'];
            } else {
                // Auto-detect common relationships
                $relationships[$modelName] = $this->autoDetectRelationships($modelName, $modelConfig, $models);
            }
        }

        return $relationships;
    }

    /**
     * Auto-detect common relationships based on field names
     * 
     * @param string $modelName Current model name
     * @param array<string, mixed> $modelConfig Model configuration
     * @param array<string, mixed> $allModels All model configurations
     * @return array<string, mixed> Detected relationships
     */
    private function autoDetectRelationships(string $modelName, array $modelConfig, array $allModels): array
    {
        $relationships = [];
        $fields = $modelConfig['allowed_fields'] ?? [];

        foreach ($fields as $field) {
            // Detect foreign key patterns (ends with _id)
            if (str_ends_with($field, '_id') && $field !== 'id') {
                $relatedModel = str_replace('_id', '', $field);
                
                // Check if related model exists
                if (isset($allModels[$relatedModel]) || isset($allModels[Str::plural($relatedModel)])) {
                    $targetModel = isset($allModels[$relatedModel]) ? $relatedModel : Str::plural($relatedModel);
                    
                    $relationships['belongs_to'][] = [
                        'model' => $targetModel,
                        'foreign_key' => $field,
                        'description' => "Each {$modelName} belongs to a {$targetModel}"
                    ];
                }
            }
        }

        // Check for reverse relationships (has_many)
        foreach ($allModels as $otherModelName => $otherConfig) {
            if ($otherModelName === $modelName) continue;
            
            $otherFields = $otherConfig['allowed_fields'] ?? [];
            $expectedForeignKey = Str::singular($modelName) . '_id';
            
            if (in_array($expectedForeignKey, $otherFields)) {
                $relationships['has_many'][] = [
                    'model' => $otherModelName,
                    'foreign_key' => $expectedForeignKey,
                    'description' => "Each {$modelName} has many {$otherModelName}"
                ];
            }
        }

        return $relationships;
    }

    /**
     * Generate query examples for AI reference
     * 
     * @param array<string, mixed> $models All model configurations
     * @return array<string, mixed> Query examples by use case
     */
    private function generateQueryExamples(array $models): array
    {
        $examples = [
            'basic_queries' => [],
            'filtered_queries' => [],
            'relationship_queries' => [],
            'reporting_queries' => [],
            'analytical_queries' => []
        ];

        foreach ($models as $modelName => $modelConfig) {
            $dateField = $modelConfig['date_field'] ?? 'created_at';
            
            // Basic query examples
            $examples['basic_queries'][] = [
                'description' => "Get recent {$modelName}",
                'query' => [
                    'model' => $modelName,
                    'where' => [
                        ['field' => $dateField, 'operator' => '>=', 'value' => '2024-01-01']
                    ],
                    'limit' => 50
                ]
            ];

            // Filtered query examples
            if (isset($modelConfig['common_filters'])) {
                foreach ($modelConfig['common_filters'] as $filter) {
                    $examples['filtered_queries'][] = [
                        'description' => "Get {$modelName} filtered by {$filter['field']}",
                        'query' => [
                            'model' => $modelName,
                            'where' => [
                                ['field' => $dateField, 'operator' => '>=', 'value' => '2024-01-01'],
                                ['field' => $filter['field'], 'operator' => $filter['operator'], 'value' => $filter['example_value']]
                            ]
                        ]
                    ];
                }
            }

            // Reporting examples
            if (isset($modelConfig['report_fields'])) {
                $examples['reporting_queries'][] = [
                    'description' => "Get {$modelName} report data",
                    'query' => [
                        'model' => $modelName,
                        'select' => $modelConfig['report_fields'],
                        'where' => [
                            ['field' => $dateField, 'operator' => 'BETWEEN', 'value' => ['2024-01-01', '2024-01-31']]
                        ],
                        'order' => ['field' => $dateField, 'direction' => 'DESC']
                    ]
                ];
            }
        }

        return $examples;
    }

    /**
     * Generate business context documentation
     * 
     * @param array<string, mixed> $models All model configurations
     * @return array<string, mixed> Business context information
     */
    private function generateBusinessContext(array $models): array
    {
        return [
            'domain_overview' => 'Database contains business entities with field-level access control',
            'data_flow' => $this->generateDataFlowDocumentation($models),
            'business_rules' => $this->generateBusinessRules($models),
            'common_use_cases' => $this->generateUseCases($models),
            'data_privacy' => [
                'pii_handling' => 'All PII fields are automatically masked in responses',
                'field_whitelisting' => 'Only explicitly allowed fields can be accessed',
                'audit_logging' => 'All queries are logged with unique audit IDs'
            ]
        ];
    }

    /**
     * Analyze data sensitivity for a model
     * 
     * @param array<string, mixed> $modelConfig Model configuration
     * @return array<string, mixed> Sensitivity analysis
     */
    private function analyzeDataSensitivity(array $modelConfig): array
    {
        $piiFields = $modelConfig['pii_fields'] ?? [];
        $sensitiveFields = $modelConfig['sensitive_fields'] ?? [];

        return [
            'has_pii' => !empty($piiFields),
            'pii_fields' => array_keys($piiFields),
            'sensitive_fields' => $sensitiveFields,
            'privacy_level' => $this->calculatePrivacyLevel($piiFields, $sensitiveFields),
            'masking_required' => !empty($piiFields)
        ];
    }

    /**
     * Calculate privacy level based on sensitive data
     * 
     * @param array<string, string> $piiFields PII field mappings
     * @param array<string> $sensitiveFields Sensitive field names
     * @return string Privacy level (low, medium, high)
     */
    private function calculatePrivacyLevel(array $piiFields, array $sensitiveFields): string
    {
        if (!empty($piiFields) || count($sensitiveFields) > 3) {
            return 'high';
        } elseif (count($sensitiveFields) > 0) {
            return 'medium';
        }
        return 'low';
    }

    /**
     * Generate field description from field name
     * 
     * @param string $field Field name
     * @return string Generated description
     */
    private function generateFieldDescription(string $field): string
    {
        $descriptions = [
            'id' => 'Unique identifier',
            'name' => 'Display name',
            'email' => 'Email address',
            'phone' => 'Phone number',
            'status' => 'Current status',
            'created_at' => 'Creation timestamp',
            'updated_at' => 'Last update timestamp',
            'tenant_id' => 'Tenant identifier',
            'user_id' => 'Reference to user',
            'customer_id' => 'Reference to customer',
            'order_id' => 'Reference to order',
            'total_amount' => 'Total monetary amount',
            'order_number' => 'Unique order identifier',
            'order_date' => 'Date when order was placed'
        ];

        return $descriptions[$field] ?? ucwords(str_replace(['_', '-'], ' ', $field));
    }

    /**
     * Generate data flow documentation
     * 
     * @param array<string, mixed> $models All model configurations
     * @return array<string, mixed> Data flow information
     */
    private function generateDataFlowDocumentation(array $models): array
    {
        return [
            'description' => 'Data accessed through field-whitelisted queries',
            'entry_points' => array_keys($models),
            'common_patterns' => [
                'field_whitelisting' => 'Only allowed fields can be accessed',
                'date_filtering' => 'Date-based filtering recommended for performance',
                'pii_masking' => 'Sensitive data automatically masked in responses'
            ]
        ];
    }

    /**
     * Generate business rules documentation
     * 
     * @param array<string, mixed> $models All model configurations
     * @return array<string> Business rules
     */
    private function generateBusinessRules(array $models): array
    {
        return [
            'Only whitelisted fields can be accessed in queries',
            'Date filtering is recommended to prevent full table scans',
            'PII data is automatically masked in all responses',
            'Query results are limited to prevent resource exhaustion',
            'All operations are audited with unique identifiers'
        ];
    }

    /**
     * Generate common use cases
     * 
     * @param array<string, mixed> $models All model configurations
     * @return array<string, mixed> Use case documentation
     */
    private function generateUseCases(array $models): array
    {
        return [
            'reporting' => 'Generate business reports with date range filtering',
            'analytics' => 'Analyze trends and patterns in business data',
            'monitoring' => 'Monitor system health and user activity',
            'compliance' => 'Extract data for regulatory compliance',
            'support' => 'Customer support data lookup with privacy protection'
        ];
    }

    /**
     * Export schema documentation to file
     * 
     * @param string $format Export format (json, markdown, yaml)
     * @return string Exported content
     * 
     * @throws \InvalidArgumentException If format is not supported
     */
    public function exportSchema(string $format = 'json'): string
    {
        $documentation = $this->generateSchemaDocumentation();

        return match ($format) {
            'json' => json_encode($documentation, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'markdown' => $this->convertToMarkdown($documentation),
            'yaml' => yaml_emit($documentation),
            default => throw new \InvalidArgumentException("Unsupported export format: {$format}")
        };
    }

    /**
     * Convert documentation to Markdown format
     * 
     * @param array<string, mixed> $documentation Schema documentation
     * @return string Markdown content
     */
    private function convertToMarkdown(array $documentation): string
    {
        $markdown = "# Database Schema Documentation\n\n";
        $markdown .= "Generated: {$documentation['metadata']['generated_at']}\n";
        $markdown .= "Total Models: {$documentation['metadata']['total_models']}\n\n";

        $markdown .= "## Models\n\n";
        foreach ($documentation['models'] as $model) {
            $markdown .= "### {$model['name']}\n\n";
            $markdown .= "**Description:** {$model['description']}\n";
            $markdown .= "**Business Purpose:** {$model['business_purpose']}\n";
            $markdown .= "**Table:** `{$model['table']}`\n";
            if ($model['date_field']) {
                $markdown .= "**Date Field:** `{$model['date_field']}`\n";
            }
            $markdown .= "\n";

            $markdown .= "#### Fields\n\n";
            $markdown .= "| Field | Type | Description | PII |\n";
            $markdown .= "|-------|------|-------------|-----|\n";

            foreach ($model['fields'] as $field) {
                $pii = $field['is_pii'] ? '✅' : '❌';
                $markdown .= "| `{$field['name']}` | {$field['type']} | {$field['description']} | {$pii} |\n";
            }
            $markdown .= "\n";
        }

        $markdown .= "## Query Examples\n\n";
        foreach ($documentation['query_examples']['basic_queries'] as $example) {
            $markdown .= "### {$example['description']}\n\n";
            $markdown .= "```json\n" . json_encode($example['query'], JSON_PRETTY_PRINT) . "\n```\n\n";
        }

        return $markdown;
    }
}
