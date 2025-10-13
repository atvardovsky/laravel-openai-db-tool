<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Services;

use Atvardovsky\LaravelOpenAIDBTool\Contracts\PiiMaskerInterface;
use Illuminate\Contracts\Container\Container;

/**
 * PII Masking Service
 * 
 * Coordinates PII masking across the application using strategy pattern.
 * Resolves masking strategies from the container and applies them to
 * sensitive data in query results, logs, and response text.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Services
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @api
 * @security Central service for coordinating PII protection
 */
class PiiMaskingService
{
    /**
     * Laravel container for strategy resolution
     * 
     * @var Container
     */
    private Container $container;
    
    /**
     * Configuration array
     * 
     * @var array<string, mixed>
     */
    private array $config;

    /**
     * Initialize PII masking service
     * 
     * @param Container $container Laravel container for dependency resolution
     * @param array<string, mixed> $config PII masking configuration
     */
    public function __construct(Container $container, array $config = [])
    {
        $this->container = $container;
        $this->config = $config;
    }

    /**
     * Apply PII masking to query results
     * 
     * Masks sensitive fields in database query results using configured
     * masking strategies for each PII field type.
     * 
     * @param array<int, array<string, mixed>> $results Raw query results
     * @param array<string, mixed> $modelConfig Model configuration with PII field mappings
     * @return array<int, array<string, mixed>> Results with PII fields masked
     * 
     * @security Protects sensitive data in query responses
     */
    public function maskResults(array $results, array $modelConfig): array
    {
        if (!$this->isEnabled() || empty($modelConfig['pii_fields'])) {
            return $results;
        }

        foreach ($results as &$row) {
            foreach ($modelConfig['pii_fields'] as $field => $type) {
                if (isset($row[$field])) {
                    $row[$field] = $this->maskValue($row[$field], $type);
                }
            }
        }

        return $results;
    }

    /**
     * Mask PII values in text content
     * 
     * Searches for and masks PII values that appear in answer summaries,
     * highlights, context descriptions, and other text outputs.
     * 
     * @param string $text Text content that may contain PII
     * @param array<string, mixed> $modelConfig Model configuration with PII field mappings
     * @param array<string, mixed> $whereConditions WHERE conditions that may contain PII
     * @return string Text with PII values masked
     * 
     * @security Prevents PII exposure in human-readable text
     */
    public function maskTextContent(string $text, array $modelConfig, array $whereConditions = []): string
    {
        if (!$this->isEnabled() || empty($modelConfig['pii_fields'])) {
            return $text;
        }

        $maskedText = $text;
        
        // Mask values from WHERE conditions that target PII fields
        foreach ($whereConditions as $condition) {
            if (isset($condition['field'], $condition['value']) && 
                isset($modelConfig['pii_fields'][$condition['field']])) {
                
                $type = $modelConfig['pii_fields'][$condition['field']];
                $originalValue = (string) $condition['value'];
                $maskedValue = $this->maskValue($originalValue, $type);
                
                $maskedText = str_replace($originalValue, $maskedValue, $maskedText);
            }
        }

        return $maskedText;
    }

    /**
     * Mask a single PII value using appropriate strategy
     * 
     * Resolves the masking strategy for the given type and applies it
     * to the provided value. Returns original value if strategy not found.
     * 
     * @param string|null $value The value to mask
     * @param string $type The PII type (e.g., 'email', 'phone')
     * @return string|null The masked value
     * 
     * @security Core masking logic with strategy resolution
     */
    public function maskValue(?string $value, string $type): ?string
    {
        if ($value === null || !$this->isEnabled()) {
            return $value;
        }

        $strategies = $this->config['strategies'] ?? [];
        
        if (!isset($strategies[$type])) {
            // No strategy configured for this type, return as-is
            return $value;
        }

        try {
            $masker = $this->container->make($strategies[$type]);
            
            if (!$masker instanceof PiiMaskerInterface) {
                throw new \InvalidArgumentException("Masker for type '{$type}' must implement PiiMaskerInterface");
            }
            
            return $masker->mask($value);
            
        } catch (\Exception $e) {
            // Log error and return masked placeholder to avoid exposing PII
            \Log::warning("PII masking failed for type '{$type}': " . $e->getMessage());
            return str_repeat('*', strlen($value));
        }
    }

    /**
     * Check if PII masking is enabled
     * 
     * @return bool True if masking is enabled in configuration
     */
    public function isEnabled(): bool
    {
        return $this->config['enabled'] ?? true;
    }

    /**
     * Get available masking strategies
     * 
     * Returns array of configured masking strategies for introspection
     * and debugging purposes.
     * 
     * @return array<string, string> Array mapping type to strategy class
     */
    public function getStrategies(): array
    {
        return $this->config['strategies'] ?? [];
    }
}
