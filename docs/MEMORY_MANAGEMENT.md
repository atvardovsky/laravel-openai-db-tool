# Memory Management & Aging Configuration

This guide explains how to configure memory aging and cleanup for conversation state and query results to optimize storage, performance, and privacy compliance.

## 🧠 **Why Memory Aging Matters**

### **The Problems:**
- **Storage Bloat**: Conversations and cached results accumulate over time
- **Privacy Concerns**: Old PII data should be automatically purged
- **Performance Impact**: Large cache sizes slow down operations  
- **Compliance Requirements**: Data retention policies require automatic cleanup
- **Cost Optimization**: Reduce storage costs in production

### **Without Memory Aging:**
```
Day 1: 10 conversations, 50 MB cache
Day 7: 70 conversations, 350 MB cache  
Day 30: 300 conversations, 1.5 GB cache
Day 90: 900 conversations, 4.5 GB cache 💥
```

### **With Memory Aging:**
```
Day 1: 10 conversations, 50 MB cache
Day 7: 15 conversations, 75 MB cache (old data cleaned)
Day 30: 20 conversations, 100 MB cache (steady state)
Day 90: 25 conversations, 125 MB cache (optimized) ✅
```

## ⚙️ **Configuration Options**

### **Basic Memory Settings**

```php
// config/db_tool.php
'memory' => [
    'enabled' => true,
    'query_results_ttl' => 3600,     // 1 hour - cached query results (0 = infinite)
    'conversation_ttl' => 172800,    // 2 days - conversation history (0 = infinite)
    'schema_cache_ttl' => 86400,     // 1 day - schema documentation
    'max_conversation_length' => 50, // Max queries per conversation
    'auto_cleanup' => true,          // Enable scheduled cleanup
],
```

### **Privacy & Compliance Settings**

```php
'cleanup' => [
    'aggressive_cleanup_after' => 7,    // 7 days - complete removal
    'soft_delete_period' => 30,         // 30 days - soft delete period
    'audit_retention' => 90,            // 90 days - audit log retention
    'pii_result_max_age' => 2,          // 2 hours - PII data max age
],
```

### **Environment Variable Override**

```env
# .env file - customize for your environment
DB_TOOL_QUERY_RESULTS_TTL=7200        # 2 hours (0 = infinite)
DB_TOOL_CONVERSATION_TTL=259200       # 3 days (0 = infinite)
DB_TOOL_MAX_CONVERSATION_LENGTH=10    # Max 10 summaries per conversation
DB_TOOL_PII_MAX_AGE_HOURS=1           # 1 hour for PII
DB_TOOL_AUTO_CLEANUP=true
DB_TOOL_PRIVACY_MODE=true             # Enable for GDPR compliance
```

## 🕐 **Aging Strategies**

### **1. Tiered Memory Aging**

Different data types have different retention needs:

```php
'memory' => [
    // Quick expiration for sensitive data
    'pii_result_max_age' => 2,          // 2 hours
    
    // Medium retention for query results  
    'query_results_ttl' => 3600,        // 1 hour (0 = infinite)
    
    // Longer retention for conversations
    'conversation_ttl' => 172800,       // 2 days (0 = infinite)
    
    // Extended retention for schema (rarely changes)
    'schema_cache_ttl' => 86400,        // 1 day
    
    // Conversation entry limits (independent of time)
    'max_conversation_length' => 50,    // Keep only last 50 queries
],
```

### **2. Privacy Mode Aging**

For GDPR/privacy-sensitive environments:

```php
'privacy_mode' => true,

// When privacy mode is enabled:
// - PII results: 30 minutes max
// - Query results: 15 minutes max  
// - Conversations: 4 hours max
// - Aggressive cleanup every 15 minutes
```

### **3. Development vs Production**

```php
// Development environment (.env.local)
DB_TOOL_CONVERSATION_TTL=86400        # 1 day (shorter for testing)
DB_TOOL_MAX_CONVERSATION_LENGTH=10    # Small history for development
DB_TOOL_AUTO_CLEANUP=false           # Manual cleanup for debugging

// Production environment (.env)  
DB_TOOL_CONVERSATION_TTL=172800       # 2 days (business requirement)
DB_TOOL_MAX_CONVERSATION_LENGTH=100   # Larger history for production
DB_TOOL_PRIVACY_MODE=true            # GDPR compliance
DB_TOOL_AUTO_CLEANUP=true            # Automatic cleanup
```

### **4. Infinite TTL Configuration**

For long-running conversations that should never expire by time:

```php
// Infinite conversations but limited history
DB_TOOL_CONVERSATION_TTL=0            # Never expire by time
DB_TOOL_MAX_CONVERSATION_LENGTH=20    # But keep only last 20 summaries
DB_TOOL_QUERY_RESULTS_TTL=0           # Never expire query cache

// Result: Conversations live forever but with controlled memory usage
```

## 🔧 **Manual Memory Management**

### **Cleanup Commands**

```bash
# Show current memory usage
php artisan db-tool:cleanup-memory --stats

# See what would be cleaned (dry run)
php artisan db-tool:cleanup-memory --dry-run

# Perform actual cleanup
php artisan db-tool:cleanup-memory

# Force cleanup regardless of schedule
php artisan db-tool:cleanup-memory --force
```

### **Scheduled Cleanup**

Add to your Laravel scheduler:

```php
// app/Console/Kernel.php
protected function schedule(Schedule $schedule)
{
    // Automatic memory cleanup based on configuration
    $frequency = config('db_tool.memory.cleanup_frequency', 'hourly');
    
    $schedule->command('db-tool:cleanup-memory')
             ->$frequency()
             ->withoutOverlapping()
             ->runInBackground();
             
    // Aggressive cleanup for privacy mode
    if (config('db_tool.memory.privacy_mode')) {
        $schedule->command('db-tool:cleanup-memory --force')
                 ->everyFifteenMinutes()
                 ->withoutOverlapping();
    }
}
```

## 📊 **Memory Aging Examples**

### **Standard Configuration (Business Use)**

```env
# Balanced approach for business applications
DB_TOOL_CONVERSATION_TTL=172800      # 2 days
DB_TOOL_QUERY_RESULTS_TTL=3600       # 1 hour
DB_TOOL_PII_MAX_AGE_HOURS=4          # 4 hours
DB_TOOL_AUTO_CLEANUP=true
```

**Result:**
- Conversations maintained for 2 days (allows follow-up questions)
- Query results cached for 1 hour (performance optimization)
- PII data expires after 4 hours (privacy protection)
- Automatic cleanup maintains steady state

### **High-Privacy Configuration (Healthcare/Finance)**

```env
# Aggressive cleanup for sensitive industries
DB_TOOL_CONVERSATION_TTL=14400       # 4 hours
DB_TOOL_QUERY_RESULTS_TTL=900        # 15 minutes
DB_TOOL_PII_MAX_AGE_HOURS=1          # 1 hour
DB_TOOL_PRIVACY_MODE=true
DB_TOOL_AUTO_CLEANUP=true
```

**Result:**
- Very short conversation memory (4 hours max)
- Minimal query result caching (15 minutes)
- Rapid PII expiration (1 hour)
- Privacy mode enables aggressive cleanup

### **Development Configuration**

```env
# Extended retention for development and testing
DB_TOOL_CONVERSATION_TTL=604800      # 7 days
DB_TOOL_QUERY_RESULTS_TTL=7200       # 2 hours
DB_TOOL_AUTO_CLEANUP=false           # Manual cleanup for debugging
```

## 🛡️ **Privacy & Compliance Features**

### **Automatic PII Expiration**

```php
// PII-containing results automatically expire faster
if ($result['annotations']['type'] === 'pii_masking') {
    $ttl = config('db_tool.cleanup.pii_result_max_age') * 3600; // Hours to seconds
    // Even masked PII results expire quickly
}
```

### **GDPR Compliance Mode**

```php
'privacy_mode' => true,

// Enables:
// - Aggressive cleanup schedules
// - Shorter retention periods  
// - Automatic audit trail cleanup
// - Privacy-focused default settings
```

### **Data Subject Rights**

```bash
# Remove all data for a specific conversation/user
php artisan db-tool:cleanup-memory --conversation-id=conv_123 --force

# Complete privacy wipe (future feature)
php artisan db-tool:privacy-wipe --tenant=tenant-123 --user=user-456
```

## 📈 **Performance Impact**

### **Memory Usage Optimization**

| Configuration | Memory Usage | Performance | Privacy |
|---------------|--------------|-------------|---------|
| **No Aging** | 4.5 GB (90 days) | Slow | Poor |
| **Standard** | 125 MB (steady) | Fast | Good |
| **Privacy Mode** | 50 MB (minimal) | Fastest | Excellent |

### **Cleanup Performance**

```bash
# Typical cleanup results
✅ Cleanup completed successfully
📈 Cleanup Results:
┌─────────────────────┬───────┐
│ Item                │ Count │
├─────────────────────┼───────┤
│ Conversations Cleaned│ 15    │
│ Results Cleaned     │ 47    │
│ Memory Freed        │ 12.3 MB│
│ Execution Time      │ 245 ms│
└─────────────────────┴───────┘
```

## 🔄 **Automated Lifecycle**

### **Memory Lifecycle Flow**

```
Query Executed → Cached with TTL → Cleanup Check → Expire → Remove
     ↓              ↓                    ↓           ↓         ↓
   Store         Age Check         Scheduled      Purge    Free RAM
  (0 min)       (15 min)          (1 hour)     (2 days)  (complete)
```

### **PII Data Lifecycle**

```
PII Query → Masked Result → Short Cache → Aggressive Cleanup → Gone
    ↓           ↓              ↓              ↓               ↓
  Execute    Protect       Store (2hr)    Auto-expire    Privacy ✅
```

## 💡 **Best Practices**

### **1. Configure Based on Use Case**

```php
// E-commerce (moderate sensitivity)
'conversation_ttl' => 172800,    // 2 days for customer service
'pii_result_max_age' => 4,       // 4 hours for masked emails

// Healthcare (high sensitivity)  
'conversation_ttl' => 14400,     // 4 hours only
'pii_result_max_age' => 1,       // 1 hour for any PII
'privacy_mode' => true,          // Aggressive cleanup

// Analytics (low sensitivity)
'conversation_ttl' => 604800,    // 7 days for complex analysis
'query_results_ttl' => 7200,     // 2 hours for performance
```

### **2. Monitor Memory Usage**

```bash
# Regular monitoring
php artisan db-tool:cleanup-memory --stats

# Set up alerts when memory usage is high
if memory_usage > threshold:
    run cleanup --force
```

### **3. Schedule Appropriate Cleanup**

```php
// High-traffic applications
$schedule->command('db-tool:cleanup-memory')->everyFifteenMinutes();

// Standard applications  
$schedule->command('db-tool:cleanup-memory')->hourly();

// Low-traffic applications
$schedule->command('db-tool:cleanup-memory')->daily();
```

## 🎯 **Real-World Examples**

### **Customer Service Application**

```env
# Support team needs conversation history for context
DB_TOOL_CONVERSATION_TTL=259200      # 3 days (follow-up tickets)
DB_TOOL_QUERY_RESULTS_TTL=1800       # 30 minutes (active sessions)
DB_TOOL_PII_MAX_AGE_HOURS=2          # 2 hours (support data)
```

### **Financial Analytics**

```env
# Compliance requires aggressive PII cleanup
DB_TOOL_CONVERSATION_TTL=14400       # 4 hours max
DB_TOOL_PII_MAX_AGE_HOURS=1          # 1 hour for any financial PII
DB_TOOL_PRIVACY_MODE=true            # Full privacy compliance
DB_TOOL_AUDIT_RETENTION_DAYS=2555    # 7 years for financial audit
```

### **Development Environment**

```env
# Extended retention for debugging and development
DB_TOOL_CONVERSATION_TTL=604800      # 7 days for development
DB_TOOL_AUTO_CLEANUP=false           # Manual cleanup
DB_TOOL_PII_MAX_AGE_HOURS=24         # 24 hours for testing
```

## 🔍 **Monitoring & Alerts**

### **Memory Usage Monitoring**

```bash
# Daily memory check script
#!/bin/bash
STATS=$(php artisan db-tool:cleanup-memory --stats --no-interaction)
if [[ $STATS == *"cleanup_needed: true"* ]]; then
    php artisan db-tool:cleanup-memory --force
    echo "Memory cleanup performed automatically"
fi
```

### **Performance Metrics**

```php
// Monitor cleanup performance
$stats = app(ConversationStateService::class)->getMemoryStats();

if ($stats['estimated_memory_mb'] > 500) {
    // Alert: High memory usage
    Log::warning('DB Tool memory usage high', $stats);
}
```

This memory aging system ensures your application maintains optimal performance while automatically complying with privacy requirements and data retention policies. The configurable approach allows you to balance between functionality and privacy based on your specific business needs.
