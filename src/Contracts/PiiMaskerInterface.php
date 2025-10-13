<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Contracts;

/**
 * PII Masking Strategy Interface
 * 
 * Defines the contract for PII masking implementations.
 * All PII masking strategies must implement this interface.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Contracts
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @api
 * @security Interface for protecting sensitive data
 */
interface PiiMaskerInterface
{
    /**
     * Mask a sensitive value
     * 
     * Transforms sensitive data while preserving utility for analysis.
     * Implementation should be deterministic and reversible only with
     * appropriate authorization.
     * 
     * @param string|null $value The sensitive value to mask
     * @return string|null The masked value or null if input was null
     * 
     * @security Core method for PII protection
     */
    public function mask(?string $value): ?string;
    
    /**
     * Get the masking strategy type
     * 
     * Returns a unique identifier for this masking strategy.
     * Used for logging and debugging purposes.
     * 
     * @return string Strategy type identifier (e.g., 'email', 'phone')
     */
    public function getType(): string;
}
