# Conversation Management & Context Optimization

This guide explains how to manage conversation state and optimize context usage when AI models work with database queries over extended conversations.

## 🎯 **The Challenge**

### **Context Limit Problems:**
- **Database Results**: Large query results consume massive tokens
- **Schema Documentation**: Comprehensive schemas can be 10K+ tokens
- **Conversation History**: Accumulates over multiple queries
- **Token Efficiency**: Need to maintain context without re-sending everything

### **Example Problem:**
```
Turn 1: "Show customers" → 50K tokens (large result set)
Turn 2: "Get their orders" → 50K + 75K = 125K tokens (approaching limits)
Turn 3: "Analyze trends" → Context limit exceeded! 💥
```

## ✅ **Built-in Solutions**

### **1. Smart Result Limiting**

The package automatically limits context consumption:

```php
// Automatic context optimization
'response' => [
    'max_preview_rows' => 10,    // Only 10 sample rows, not thousands
    'max_highlights' => 5,       // Key insights only
]

// Result includes metadata without full data
{
  "answer": "Found 10,247 customers matching criteria",
  "data_preview": [/* Only 10 samples */],
  "tech": {
    "row_count": 10247,     // AI knows total count
    "truncated": true       // AI knows there's more data
  }
}
```

### **2. Result References (Planned)**

Store results and reference them in conversation:

```json
// Query response includes reference
{
  "answer": "Found 247 customers. Top performers shown.",
  "data_preview": [/* 10 samples */],
  "tech": {
    "result_ref": "qr_abc123",  // Reference to full result
    "row_count": 247
  }
}

// AI can reference without re-querying
"Based on previous customer analysis [ref: qr_abc123], let me get their orders..."
```

### **3. Progressive Disclosure**

AI discovers data incrementally:

```
Turn 1: "How many customers?" 
→ Answer: "5,247 customers total" (minimal context)

Turn 2: "Show top 10 by revenue"
→ Query with limit: 10 (focused data)

Turn 3: "Get details for customer #123"  
→ Specific query (targeted context)
```

## 🚀 **Advanced Conversation Strategies**

### **1. Conversation State Compression**

Instead of keeping full conversation, use summaries:

```json
{
  "conversation_state": {
    "queries_executed": 3,
    "current_focus": "Customer analysis for tenant-123",
    "key_findings": [
      "5,247 total customers",
      "Top customer: John Smith ($12,500)",
      "January revenue: $45,230"
    ],
    "available_data": [
      "customer_list_ref_abc123",
      "order_summary_ref_def456"  
    ],
    "next_suggested_actions": [
      "Analyze customer segments",
      "Review order patterns",
      "Compare with previous periods"
    ]
  }
}
```

### **2. Schema Context Optimization**

**Problem**: Full schema docs can be 20K+ tokens

**Solution**: Load schema sections on-demand

```
❌ Load entire schema at start (20K tokens)

✅ Progressive schema loading:
Turn 1: Load user model schema only (2K tokens)
Turn 2: Load order model schema when needed (2K tokens)  
Turn 3: Load relationships when analyzing connections (1K tokens)
```

### **3. Query Result Summarization**

Transform large datasets into insights:

```json
// Instead of returning 1000 order records:
{
  "answer": "Analyzed 1,247 orders",
  "insights": [
    "Average order: $125.50",
    "Top category: Electronics (45%)",
    "Peak day: Fridays",
    "Growth: +15% vs last month"
  ],
  "sample_data": [/* 3 representative orders */],
  "aggregations": {
    "total_revenue": 156487.50,
    "order_count": 1247,
    "avg_order_value": 125.50
  }
}
```

## 🔧 **Implementation Patterns**

### **1. Conversation ID Tracking**

```php
// Include conversation ID in queries
$response = AIResponses::withTools(['db.query'])
    ->withContext(['conversation_id' => 'conv_123'])
    ->respond($messages);
```

### **2. Smart Caching Strategy**

```php
// Cache strategy for different data types
$cacheConfig = [
    'query_results' => 3600,     // 1 hour - for result references
    'schema_docs' => 86400,      // 24 hours - schema doesn't change often
    'conversation_state' => 7200, // 2 hours - active conversation context
    'aggregations' => 1800       // 30 minutes - summary statistics
];
```

### **3. Context-Aware Response Modes**

```php
// Different response modes based on context usage
public function execute(array $params): array {
    $conversationId = $params['conversation_id'] ?? null;
    $mode = $params['response_mode'] ?? 'full';
    
    switch ($mode) {
        case 'summary':
            return $this->generateSummaryResponse($results, $params);
        case 'reference':  
            return $this->generateReferenceResponse($results, $params);
        case 'insights':
            return $this->generateInsightsResponse($results, $params);
        default:
            return $this->generateFullResponse($results, $params);
    }
}
```

## 📊 **Context Usage Examples**

### **Efficient Conversation Flow:**

```
User: "Show me customer metrics for this month"

Turn 1 Context Usage: ~3K tokens
├── Query: Get customer count and top 10
├── Response: Summary + sample data
└── Store reference: customer_metrics_ref_123

User: "What about their order patterns?"

Turn 2 Context Usage: ~4K tokens  
├── Previous context: "Found 1,247 customers [ref: customer_metrics_ref_123]"
├── Query: Get order patterns 
├── Response: Order insights + patterns
└── No need to resend customer data!

User: "Compare with last month"

Turn 3 Context Usage: ~5K tokens
├── Previous context: Compressed summary of findings
├── Query: Get previous month data
└── Response: Comparative analysis
```

### **Token Optimization Results:**

| Approach | Token Usage | Data Access |
|----------|-------------|-------------|
| **Naive** | 150K+ tokens | Full results each time |
| **Smart Limiting** | 30K tokens | Sample + metadata |
| **Result References** | 15K tokens | Reference previous results |
| **Conversation State** | 8K tokens | Compressed summaries |

## 🎯 **Best Practices**

### **1. Query Strategy**
```
✅ Start broad: "How many customers?"  
✅ Narrow down: "Show top 10 by revenue"
✅ Deep dive: "Get details for customer #123"

❌ "Show me all customer and order data" (context explosion)
```

### **2. Response Management**
```
✅ Use data_preview for samples
✅ Use answer for summaries  
✅ Use tech.row_count for totals
✅ Reference previous results

❌ Return full datasets in conversation
```

### **3. Schema Usage**
```
✅ Search specific model schemas when needed
✅ Cache field descriptions in conversation  
✅ Reference relationships only when joining

❌ Load entire schema upfront
```

## 🔄 **Recommended Implementation**

### **Phase 1: Current State** ✅
- Smart result limiting (max 10 preview rows)
- Structured response format
- Context-efficient design

### **Phase 2: Result References** (Next)
- Store query results with reference IDs
- Conversation state service integration
- Reference-based follow-up queries

### **Phase 3: Advanced Context** (Future)
- Conversation summarization
- Automatic context compression
- Intelligent schema caching

## 💡 **Usage Examples**

### **Multi-Turn Database Analysis:**

```
Turn 1:
User: "How's our business performing?"
AI: Queries overview metrics → Gets counts, totals, key insights
Response: "5,247 customers, 12,439 orders, $2.1M revenue this quarter"
Context: ~2K tokens

Turn 2: 
User: "Who are our top customers?"
AI: References previous context → Queries top customers  
Response: "Top 10 customers with $125K revenue (25% of total)"
Context: ~3K tokens (cumulative)

Turn 3:
User: "Show me their order history"
AI: Uses customer IDs from previous query → Gets order details
Response: "Analysis of top customer orders shows consistent monthly purchases"
Context: ~4K tokens (efficiently managed)
```

This approach maintains **rich conversational context** while staying **well within token limits**, enabling sophisticated multi-turn database analysis workflows.

The key is the package's **context-aware design** combined with smart conversation state management - the AI gets all the data it needs while using tokens efficiently.
