<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Services;

use Atvardovsky\LaravelOpenAIResponses\Services\AIResponsesService;

/**
 * Conversation-Aware Query Helper
 * 
 * Provides a high-level interface for executing AI-powered database queries
 * with automatic conversation context management. This helper wraps the core
 * AIResponsesService and handles conversation state automatically.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Services
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @api
 * @group Conversation Services
 */
class ConversationAwareQueryHelper
{
    /**
     * AI Responses Service
     */
    private AIResponsesService $aiService;

    /**
     * Conversation State Service
     */
    private ConversationStateService $conversationService;

    /**
     * Initialize the helper
     */
    public function __construct(
        AIResponsesService $aiService,
        ConversationStateService $conversationService
    ) {
        $this->aiService = $aiService;
        $this->conversationService = $conversationService;
    }

    /**
     * Execute a natural language query with conversation context
     * 
     * @param string $question Natural language question
     * @param string $conversationId Conversation UUID
     * @param int|null $userId User ID for persistence
     * @param array $options Additional options (temperature, model, etc.)
     * @return array OpenAI response
     */
    public function query(string $question, string $conversationId, ?int $userId = null, array $options = []): array
    {
        // Validate input
        if (empty($question)) {
            throw new \InvalidArgumentException('Question cannot be empty');
        }
        
        // Build system message with conversation context
        $systemMessage = $this->buildSystemMessage($conversationId, $userId);
        
        if (empty($systemMessage)) {
            throw new \RuntimeException('Failed to build system message');
        }
        
        // Get token limits from config
        $tokenLimit = config('db_tool.conversation.token_limit', 4000);
        $keepRecentCount = config('db_tool.conversation.keep_recent_messages', 10);
        $model = $options['model'] ?? config('db_tool.conversation.default_model', 'gpt-4');
        
        // Build messages array with system message
        $messages = [
            ['role' => 'system', 'content' => $systemMessage],
        ];
        
        // Get optimized conversation history from DB (with sliding window + summarization)
        $historyMessages = $this->conversationService->getOptimizedMessages(
            $conversationId,
            $tokenLimit,
            $keepRecentCount,
            $model
        );
        
        // Merge history messages
        if (!empty($historyMessages)) {
            // Filter out the system message from history if it exists
            foreach ($historyMessages as $msg) {
                if ($msg['role'] !== 'system' || $msg['content'] !== $systemMessage) {
                    $messages[] = $msg;
                }
            }
        }
        
        // Add current user question
        $messages[] = ['role' => 'user', 'content' => $question];
        
        // Build tools array with db_query
        $tools = ['db_query'];
        
        // Add file_search tool if global schema vector store exists
        // Note: vector_store_ids must be INSIDE the tool definition per core package API
        $globalVectorStoreId = \Atvardovsky\LaravelOpenAIDBTool\Models\Setting::get('global_vector_store_id');
        if (!empty($globalVectorStoreId)) {
            $tools[] = [
                'type' => 'file_search',
                'vector_store_ids' => [$globalVectorStoreId]
            ];
        }
        
        // Merge default options
        $defaultOptions = [
            'tools' => $tools,
            'temperature' => 0.3,
            'tool_choice' => 'auto', // Let AI decide when to use tools vs provide final answer
            'parallel_tool_calls' => false, // Sequential execution: one tool call per turn
        ];
        
        $options = array_merge($defaultOptions, $options);
        
        // Call AI service
        try {
            $response = $this->aiService->respond($messages, $options);
            
            // Store user question to database AFTER successful response
            $this->conversationService->storeUserMessage($conversationId, $question, $userId);
            
            // Store assistant response to database
            $assistantMessage = $response['choices'][0]['message']['content'] ?? '';
            $toolCalls = $response['choices'][0]['message']['tool_calls'] ?? null;
            
            // CRITICAL: Store assistant message even if content is empty (tool-only turns)
            $this->conversationService->storeAssistantMessage(
                $conversationId,
                $assistantMessage ?? '',
                $toolCalls
            );
            
            return $response;
        } catch (\Exception $e) {
            // Log the error with message context for debugging
            \Log::error('AI query failed', [
                'error' => $e->getMessage(),
                'conversation_id' => $conversationId,
                'message_count' => count($messages),
                'messages_structure' => json_encode($messages)
            ]);
            throw $e;
        }
    }

    /**
     * Build system message with conversation context
     * 
     * @param string $conversationId Conversation UUID
     * @param int|null $userId User ID
     * @return string System message content
     */
    private function buildSystemMessage(string $conversationId, ?int $userId): string
    {
        // Get conversation context
        $context = $this->conversationService->getConversationContext($conversationId, 5);
        
        // Check if vector store is available
        $hasVectorStore = !empty(\Atvardovsky\LaravelOpenAIDBTool\Models\Setting::get('global_vector_store_id'));
        
        // Build message with CUSTOM BUSINESS RULES FIRST (if provided)
        $message = "";
        
        // Add custom business rules FIRST (before everything) - highest priority
        $customInstructions = config('db_tool.prompts.custom_instructions', '');
        if (!empty($customInstructions)) {
            $message .= "🔴🔴🔴 CRITICAL BUSINESS RULES - READ FIRST 🔴🔴🔴\n\n";
            $message .= $customInstructions . "\n";
        }
        
        // Get base prompt from config
        $message .= "\n" . config('db_tool.prompts.query_assistant', 'You are a database query assistant. Use the db_query tool to answer questions.');
        
        // Add vector store instructions if available
        if ($hasVectorStore) {
            $message .= config('db_tool.prompts.vector_store_instructions', '');
        }
        
        // Add available models and their schemas (concise version)
        $message .= "\n\nAVAILABLE MODELS, FIELDS, AND RELATIONSHIPS:";
        $models = config('db_tool.whitelisted_models', []);
        foreach ($models as $modelName => $modelConfig) {
            $desc = $modelConfig['description'] ?? $modelName;
            $fields = implode(', ', $modelConfig['allowed_fields']);
            $message .= "\n- {$modelName}: {$fields}";
            
            // Add relationships if available
            if (!empty($modelConfig['relationships'])) {
                if (!empty($modelConfig['relationships']['has_many'])) {
                    foreach ($modelConfig['relationships']['has_many'] as $rel) {
                        $message .= "\n  → has many {$rel['model']} (via {$rel['foreign_key']})";
                    }
                }
                if (!empty($modelConfig['relationships']['belongs_to'])) {
                    foreach ($modelConfig['relationships']['belongs_to'] as $rel) {
                        $message .= "\n  → belongs to {$rel['model']} (via {$rel['foreign_key']})";
                    }
                }
            }
        }
        
        // Get system limitations first (needed for instructions below)
        $maxLimit = config('db_tool.security.max_limit', 1000);
        $defaultLimit = config('db_tool.security.default_limit', 100);
        
        $message .= "\n\n🔴 CRITICAL - YOUR RESPONSIBILITY TO FULFILL USER REQUEST:";
        $message .= "\nYou are FULLY RESPONSIBLE for completing the user's request. This means:";
        $message .= "\n- If user asks MULTIPLE questions ('most popular product, worst product, best seller') → Make ONE db_query call per turn, sequentially";
        $message .= "\n- If user asks for large datasets that exceed limits → Use pagination (limit/offset) to retrieve ALL data needed";
        $message .= "\n- If query returns partial results → Automatically make additional queries with offset to get complete data";
        $message .= "\n- Provide explanatory text ONLY in the final answer after ALL tool calls are complete";
        $message .= "\n- Add analysis, comparisons, and interpretations in the final answer only";
        $message .= "\n- Make sure that before any actions, you 100% understand an relationship between tables.";
        $message .= "\n";
        $message .= "\n🔴 MULTIPLE QUESTIONS IN ONE REQUEST:";
        $message .= "\n- User asks: 'most popular product, most profitable product, worst product'";
        $message .= "\n- You MUST answer ALL THREE questions by making tool calls SEQUENTIALLY if needed";
        $message .= "\n- DO NOT pick just one question - answer ALL of them";
        $message .= "\n- CRITICAL RULE: When making a tool call, do NOT include ANY text content in the same response";
        $message .= "\n- Make ONLY the tool call without explanation text";
        $message .= "\n- After seeing a tool result, if there are UNANSWERED questions remaining, make ANOTHER tool call (no text)";
        $message .= "\n- ONLY provide final text answer when ALL questions have been answered via tool calls";
        $message .= "\n- Example flow: User asks 3 questions → tool call ONLY (no text) → result → tool call ONLY (no text) → result → tool call ONLY (no text) → result → THEN final text answer with analysis";
        $message .= "\n";
        $message .= "\n🔴 PAGINATION AND LARGE DATASETS:";
        $message .= "\n- Default limit is {$defaultLimit} rows, maximum is {$maxLimit}";
        $message .= "\n- If result count equals limit, there is likely more data - make another query with offset";
        $message .= "\n- ALWAYS inform user about pagination: 'Showing first 1000 of 5000 total results'";
        $message .= "\n";
        $message .= "\n🔴 EXPLAIN, DON'T JUST DUMP DATA:";
        $message .= "\n- ALWAYS provide context: 'The most profitable product is [name] with \$X in sales'";
        $message .= "\n- Add comparisons: 'This is 3x more than the second-best product'";
        $message .= "\n- Think of yourself as a data analyst, not just a query executor";
        
        $message .= "\n\nCRITICAL - Query Type Selection:";
        $message .= "\n- For 'how many', 'count', 'number of' questions → Use aggregate with COUNT (NO ORDER BY!)";
        $message .= "\n  Example: {\"model\": \"users\", \"aggregate\": [{\"function\": \"COUNT\", \"field\": \"id\", \"alias\": \"total\"}]}";
        $message .= "\n  CRITICAL: Simple aggregates without GROUP BY cannot use order parameter (MySQL syntax error)";
        $message .= "\n- For 'total amount', 'sum' questions → Use aggregate with SUM";
        $message .= "\n- For 'average' questions → Use aggregate with AVG";
        $message .= "\n- For listing/showing actual records → Use select parameter";
        $message .= "\n- For 'most popular', 'top', 'who buys most' → Use select + aggregate + group_by + order + limit";
        // Detect database driver
        $dbDriver = config('database.default');
        $dbConnection = config("database.connections.{$dbDriver}.driver", 'mysql');
        
        $message .= "\n\nDATE GROUPING - For Monthly/Yearly Analysis (DATABASE: " . strtoupper($dbConnection) . "):";
        
        if ($dbConnection === 'pgsql') {
            $message .= "\n- Use DATE_TRUNC('month', created_at) for PostgreSQL";
            $message .= "\n- Example 'most profitable month': {\"model\": \"orders\", \"select\": [\"DATE_TRUNC('month', created_at) as month\"], \"aggregate\": [{\"function\": \"SUM\", \"field\": \"total_cents\", \"alias\": \"total\"}], \"where\": [{\"field\": \"status\", \"operator\": \"IN\", \"value\": [\"paid\", \"shipped\"]}], \"group_by\": [\"DATE_TRUNC('month', created_at)\"], \"order\": {\"field\": \"total\", \"direction\": \"DESC\"}, \"limit\": 1}";
        } else {
            // MySQL, MariaDB, SQLite
            $message .= "\n- CRITICAL: Use YEAR(created_at), MONTH(created_at) for MySQL/MariaDB (NOT DATE_TRUNC!)";
            $message .= "\n- Example 'most profitable month': {\"model\": \"orders\", \"select\": [\"YEAR(created_at) as year\", \"MONTH(created_at) as month\"], \"aggregate\": [{\"function\": \"SUM\", \"field\": \"total_cents\", \"alias\": \"total\"}], \"where\": [{\"field\": \"status\", \"operator\": \"IN\", \"value\": [\"paid\", \"shipped\"]}], \"group_by\": [\"YEAR(created_at)\", \"MONTH(created_at)\"], \"order\": {\"field\": \"total\", \"direction\": \"DESC\"}, \"limit\": 1}";
        }
        
        $message .= "\n- The date functions extract underlying fields for validation, then apply in the query";
        $message .= "\n  CRITICAL: User asks for name/title → YOU MUST include it in select (use JOIN if needed)!";
        $message .= "\n  CRITICAL: Set limit based on question: 'who/the top' = 1, 'top 5' = 5, 'top products' (plural) = 10";
        $message .= "\n  CRITICAL: GROUP BY the ID field, NOT the name (to avoid duplicates)";
        $message .= "\n  Example 'who buys most, show name': {\"model\": \"orders\", \"select\": [\"users.id\", \"users.name\"], \"aggregate\": [{\"function\": \"SUM\", \"field\": \"total_cents\", \"alias\": \"total\"}], \"where\": [{\"field\": \"status\", \"operator\": \"IN\", \"value\": [\"paid\", \"shipped\"]}], \"group_by\": [\"users.id\"], \"order\": {\"field\": \"total\", \"direction\": \"DESC\"}, \"limit\": 1, \"joins\": [{\"type\": \"inner\", \"table\": \"users\", \"first\": \"orders.user_id\", \"second\": \"users.id\"}]}";
        $message .= "\n- NEVER use select when you only need a simple count/sum/average (no grouping)!";
        $message .= "\n- ONLY use fields that are listed in 'Available fields' for each model!";
        $message .= "\n- NEVER make up or guess field names - only use documented fields!";
        
        // Add system limitations and capabilities (maxLimit and defaultLimit already defined above)
        $maxOffset = config('db_tool.security.max_offset', 10000);
        $maxJoins = config('db_tool.security.max_joins', 3);
        $allowedOperators = implode(', ', config('db_tool.security.allowed_operators', []));
        $allowedAggregates = implode(', ', config('db_tool.security.allowed_aggregates', []));
        
        $message .= "\n\nSYSTEM LIMITATIONS & CAPABILITIES:";
        $message .= "\n- RESULT LIMITS: Maximum {$maxLimit} rows per query (default: {$defaultLimit})";
        $message .= "\n- PAGINATION: Use 'limit' and 'offset' to work within limits. Example: Get rows 100-200: {\"limit\": 100, \"offset\": 100}";
        $message .= "\n- OFFSET LIMIT: Maximum offset is {$maxOffset}";
        $message .= "\n- JOINS: Supported! Maximum {$maxJoins} joins per query. Use for cross-table queries.";
        $message .= "\n- JOIN TYPES: 'inner', 'left', 'right' (example: {\"joins\": [{\"type\": \"left\", \"table\": \"orders\", \"first\": \"users.id\", \"second\": \"orders.user_id\"}]})";
        $message .= "\n- OPERATORS: {$allowedOperators}";
        $message .= "\n- AGGREGATIONS: {$allowedAggregates} (with optional GROUP BY)";
        $message .= "\n- WHERE CONDITIONS: Standard SQL conditions with 'field', 'operator', 'value'";
        $message .= "\n- ORDER BY: Single field with ASC/DESC direction";
        
        $message .= "\n\nSTRATEGIES FOR COMPLEX QUERIES:";
        $message .= "\n1. **Finding records with NO related data**: Use LEFT JOIN + IS_NULL";
        $message .= "\n   Example 'users with no orders': {\"model\": \"users\", \"select\": [\"users.id\", \"users.name\"], \"joins\": [{\"type\": \"left\", \"table\": \"orders\", \"first\": \"users.id\", \"second\": \"orders.user_id\"}], \"where\": [{\"field\": \"orders.id\", \"operator\": \"IS_NULL\"}]}";
        $message .= "\n2. **Large datasets**: Use COUNT first, then LIMIT/OFFSET for pagination";
        $message .= "\n3. **Multi-table analysis**: Use JOINs or multiple queries";
        $message .= "\n4. **Performance**: Avoid large offsets (>1000)";
        
        $message .= "\n\nJOIN Usage - GET NAMES FROM RELATED TABLES:";
        $message .= "\n- When querying orders but need user name → JOIN with users table";
        $message .= "\n- ALWAYS use 'table.field' notation (e.g., 'users.id', 'orders.user_id')";
        $message .= "\n- Use relationships shown above for JOIN keys";
        $message .= "\n- Example 'who buys most': {\"model\": \"orders\", \"select\": [\"users.id\", \"users.name\"], \"aggregate\": [{\"function\": \"SUM\", \"field\": \"total_cents\", \"alias\": \"total\"}], \"where\": [{\"field\": \"status\", \"operator\": \"IN\", \"value\": [\"paid\", \"shipped\"]}], \"group_by\": [\"users.id\"], \"order\": {\"field\": \"total\", \"direction\": \"DESC\"}, \"limit\": 1, \"joins\": [{\"type\": \"inner\", \"table\": \"users\", \"first\": \"orders.user_id\", \"second\": \"users.id\"}]}";
        
        $message .= "\n\nALWAYS include these parameters in your db_query calls:";
        $message .= "\n- conversation_id: \"$conversationId\"";
        
        if ($userId !== null) {
            $message .= "\n- user_id: $userId";
        }
        
        // Add first_query instruction for new conversations
        if (empty($context['summaries'])) {
            $message .= "\n- first_query: (the user's question text - for auto-generating conversation title)";
        }
        
        // Add conversation history if available
        if (!empty($context['summaries'])) {
            $message .= "\n\nPrevious queries in this conversation:";
            foreach ($context['summaries'] as $summary) {
                $message .= "\n- Queried {$summary['model']} table, found {$summary['row_count']} rows";
                if (!empty($summary['answer_summary'])) {
                    $message .= ": {$summary['answer_summary']}";
                }
            }
        }
        
        return $message;
    }
}
