<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Masking;

use Atvardovsky\LaravelOpenAIDBTool\Contracts\PiiMaskerInterface;

/**
 * Email Address PII Masking Strategy
 * 
 * Masks email addresses while preserving domain information for utility.
 * Masks the username portion while keeping the domain visible.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Masking
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @api
 * @security Protects email addresses while maintaining data utility
 * 
 * Examples:
 * - john.doe@example.com → jo***@example.com
 * - admin@company.org → ad***@company.org  
 * - a@test.com → *@test.com
 */
class EmailMasker implements PiiMaskerInterface
{
    /**
     * Mask an email address
     * 
     * Preserves the domain part and shows only the first 2 characters
     * of the username (or 1 character if username is very short).
     * 
     * @param string|null $value The email address to mask
     * @return string|null The masked email address
     * 
     * @security Masks username while preserving domain for analysis
     */
    public function mask(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $parts = explode('@', $value);
        if (count($parts) !== 2) {
            // Invalid email format, mask everything except @ if present
            return str_contains($value, '@') 
                ? str_repeat('*', strlen($value) - 1) . '@'
                : str_repeat('*', strlen($value));
        }
        
        $username = $parts[0];
        $domain = $parts[1];
        
        $maskedUsername = $this->maskUsername($username);
        
        return $maskedUsername . '@' . $domain;
    }
    
    /**
     * Get the masking strategy type
     * 
     * @return string Strategy type identifier
     */
    public function getType(): string
    {
        return 'email';
    }
    
    /**
     * Mask the username portion of an email
     * 
     * Shows first 1-2 characters based on username length,
     * masks the rest with asterisks.
     * 
     * @param string $username The username portion to mask
     * @return string The masked username
     */
    private function maskUsername(string $username): string
    {
        $length = strlen($username);
        
        if ($length === 0) {
            return '*';
        }
        
        if ($length === 1) {
            return '*';
        }
        
        if ($length === 2) {
            return $username[0] . '*';
        }
        
        // For length >= 3, show first 2 characters
        return substr($username, 0, 2) . str_repeat('*', $length - 2);
    }
}
