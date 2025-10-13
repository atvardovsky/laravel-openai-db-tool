<?php

/**
 * Laravel API Documentation Generator Configuration
 * 
 * Configuration file for generating comprehensive API documentation
 * from the phpDoc comments in the Laravel OpenAI DB Tool package.
 */

return [
    'type' => 'static',
    'static' => [
        'prod_url' => 'https://your-api-domain.com',
    ],
    
    // Package information
    'title' => 'Laravel OpenAI DB Tool API',
    'description' => 'Secure database query tool for Laravel OpenAI Responses Core package with comprehensive security controls, PII masking, and audit logging.',
    'version' => '1.0.0',
    'base_url' => 'https://api.example.com',
    
    // Routes to document
    'routes' => [
        [
            'match' => [
                'domains' => ['*'],
                'prefixes' => ['api/*'],
                'versions' => ['v1'],
            ],
            'include' => ['*'],
            'exclude' => [],
        ],
    ],
    
    // Output settings
    'output' => 'public/docs',
    
    // What to extract from code
    'extract_from_docblocks' => true,
    'extract_from_controller_methods' => true,
    
    // Logo and branding
    'logo' => false,
    'favicon' => null,
    
    // Examples and Postman
    'postman' => [
        'enabled' => true,
        'overrides' => [
            'info.name' => 'Laravel OpenAI DB Tool API',
            'info.description' => 'Secure database querying with OpenAI integration',
        ],
    ],
    
    'openapi' => [
        'enabled' => true,
        'overrides' => [
            'info' => [
                'title' => 'Laravel OpenAI DB Tool API',
                'description' => 'A secure database query tool that integrates with OpenAI Responses Core package, providing safe SELECT queries with comprehensive security controls, PII masking, tenant isolation, and audit logging.',
                'version' => '1.0.0',
                'contact' => [
                    'name' => 'Arturo Vardovsky',
                    'email' => 'atvardovsky@gmail.com',
                ],
                'license' => [
                    'name' => 'MIT',
                    'url' => 'https://opensource.org/licenses/MIT',
                ],
            ],
            'servers' => [
                [
                    'url' => 'https://api.example.com',
                    'description' => 'Production server',
                ],
                [
                    'url' => 'https://staging-api.example.com',
                    'description' => 'Staging server',
                ],
            ],
            'tags' => [
                [
                    'name' => 'Database Tools',
                    'description' => 'Secure database querying operations',
                ],
                [
                    'name' => 'Query Service',
                    'description' => 'Core query execution with security controls',
                ],
                [
                    'name' => 'Security',
                    'description' => 'Security features and PII protection',
                ],
            ],
        ],
    ],
    
    // Security schemes
    'auth' => [
        'enabled' => true,
        'default' => false,
        'in' => 'bearer',
        'name' => 'Authorization',
        'use_value' => env('SCRIBE_AUTH_KEY'),
    ],
    
    // HTTP methods to document
    'routes_to_document' => 'GET,POST,PUT,PATCH,DELETE',
    
    // Example requests
    'strategies' => [
        'metadata' => [
            \Knuckles\Scribe\Extracting\Strategies\Metadata\GetFromDocBlocks::class,
        ],
        'urlParameters' => [
            \Knuckles\Scribe\Extracting\Strategies\UrlParameters\GetFromLaravelAPI::class,
            \Knuckles\Scribe\Extracting\Strategies\UrlParameters\GetFromUrlParamTag::class,
        ],
        'queryParameters' => [
            \Knuckles\Scribe\Extracting\Strategies\QueryParameters\GetFromFormRequest::class,
            \Knuckles\Scribe\Extracting\Strategies\QueryParameters\GetFromInlineValidator::class,
            \Knuckles\Scribe\Extracting\Strategies\QueryParameters\GetFromQueryParamTag::class,
        ],
        'headers' => [
            \Knuckles\Scribe\Extracting\Strategies\Headers\GetFromRouteRules::class,
            \Knuckles\Scribe\Extracting\Strategies\Headers\GetFromHeaderTag::class,
        ],
        'bodyParameters' => [
            \Knuckles\Scribe\Extracting\Strategies\BodyParameters\GetFromFormRequest::class,
            \Knuckles\Scribe\Extracting\Strategies\BodyParameters\GetFromInlineValidator::class,
            \Knuckles\Scribe\Extracting\Strategies\BodyParameters\GetFromBodyParamTag::class,
        ],
        'responses' => [
            \Knuckles\Scribe\Extracting\Strategies\Responses\UseResponseTag::class,
            \Knuckles\Scribe\Extracting\Strategies\Responses\UseApiResourceTags::class,
            \Knuckles\Scribe\Extracting\Strategies\Responses\UseTransformerTags::class,
            \Knuckles\Scribe\Extracting\Strategies\Responses\ResponseCalls::class,
        ],
        'responseFields' => [
            \Knuckles\Scribe\Extracting\Strategies\ResponseFields\GetFromResponseFieldTag::class,
        ],
    ],
    
    // Custom settings for our package
    'custom' => [
        'security_notice' => 'All database queries require tenant isolation and date filtering for security. PII fields are automatically masked to protect sensitive information.',
        'supported_operators' => [
            '=', '!=', '>', '>=', '<', '<=', 'IN', 'BETWEEN', 'LIKE', 'STARTS_WITH'
        ],
        'response_structure' => [
            'answer' => 'Human-readable summary of query results',
            'data_preview' => 'Array of result rows (up to 10 for preview)',
            'highlights' => 'Key query conditions and filters applied',
            'context' => 'Description of query execution context',
            'annotations' => 'Metadata about security measures and PII masking',
            'warnings' => 'Any warnings about query execution or results',
            'tech' => 'Technical metadata including execution time and audit ID',
        ],
    ],
];
