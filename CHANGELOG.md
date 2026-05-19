# Changelog

All notable changes to EcomAIBridge will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

## [1.1.0] - 2026-05-20

### Added
- Native LLM tool-calling for the in-widget chat. The chat handler now runs a 3-iteration tool-execution loop so the LLM can call `searchProducts` with structured filters (price range, category, stock, limit) instead of relying on a pre-baked products block in the system prompt. Fixes hallucinated constraints on small models (e.g. llama-3.1-8b-instant on Groq returning out-of-range products for "under $50" queries).
- `searchProducts` tool exposed via `McpTools::getChatTools()` with null-tolerant JSON Schema (`["<type>","null"]`) so providers with strict schema validation accept partial filter calls.
- `ConnectorInterface::searchProducts()` extended with `$excludeOutOfStock`, `$minPrice`, `$maxPrice`, `$category` parameters. All three built-in connectors (Woo, OpenCart, PrestaShop) implement the new filters.
- Widget chat persistence: localStorage with 60-minute TTL survives same-tab navigation (e.g. shopper clicks a recommended product card and comes back).
- Currency symbol map in widget.js — product cards now render the local symbol (₹, €, £, ¥, etc.) instead of falling back to a bare code.
- `chat.daily_cap` documented in `config.example.php` (default 10/IP/day; set 0 to disable). Was silently active before.

### Changed
- Friendly LLM error messages now reach shoppers. Provider errors (rate limit, auth, 5xx, network) are mapped to one of four user-safe strings instead of leaking raw provider output. The `ConnectorException` from `friendlyError()` is no longer hidden behind `debug.show_errors` — it was already user-safe and was meant to be visible.
- `LLMClient` payload now sends `max_completion_tokens` instead of `max_tokens` for OpenAI's gpt-5 and o-series (o1/o3/o4) models, including OpenRouter-prefixed (`openai/gpt-5-mini`) and dotted-minor (`gpt-5.4-mini`) variants. Other OpenAI-compat providers and older OpenAI models continue to receive `max_tokens`.
- CA bundle auto-detection extended for Windows/WAMP/XAMPP/Laragon installs and macOS Homebrew. Existing `chat.curl_cainfo` override still wins when set.
- `.htaccess` no longer hard-codes `RewriteBase /ecomaibridge/`. Paths now resolve relative to the `.htaccess` file location, so OSS-core works at any install path with no edit.

### Removed
- Legacy chat-handler helpers (`searchRelevantProducts`, `extractKeywords`, `filterMentionedProducts`) and the products-block path in `buildSystemPrompt()` — superseded by the tool-calling loop. ~135 lines removed.

### Breaking
- `ConnectorInterface::searchProducts()` signature changed. Custom connectors against OSS-core 1.0.0 will need to add the four new parameters. Existing call sites in core code are already updated.

## [1.0.0] - 2026-04-14

### Added
- Initial open-source release
- Core middleware with connector architecture
- WooCommerce connector (full read support)
- OpenCart connector (full read support)
- PrestaShop connector (full read support)
- Product transformer with canonical AI-optimized schema
- Action engine with 11-step validation pipeline
- REST API endpoints: products, product, categories, store, status, tools, discovery
- MCP (Model Context Protocol) server for AI tool integration
- AI chat endpoint with multi-provider LLM support
- Embeddable chat widget (widget.js)
- Manual config file with fully documented options (config.example.php)
- File-based caching with configurable TTL
- Multi-provider LLM client: Claude, OpenAI, DeepSeek, Groq, Mistral, Gemini, GLM, OpenRouter, and any OpenAI-compatible API
- AI persona and knowledge base configuration
- 13 architecture documentation files
- Full test suite
