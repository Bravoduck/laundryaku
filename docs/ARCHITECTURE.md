# Architecture

LaundryAku is a multi-service system on a single machine. Three runtimes
cooperate: Laravel owns the data and the decisions, FastAPI scores text
similarity, and the Node.js gateway owns the WhatsApp connection. This
document describes how they fit together and why.

## Services

### backend-laravel (PHP 8.2, Laravel 12, Filament 3)

The core of the system. It serves the Filament admin panel, exposes the
chatbot reply API, and owns every business rule:

- **Orders and operations**: order lifecycle and queue, machine status,
  payments and payment corrections, all with audit records.
- **Master data**: services and pricing, additional fees, promos, outlet
  settings, staff accounts and permissions (policies per resource;
  destructive master-data actions are owner-only).
- **Chatbot orchestration**: `LaundryChatbotService` receives a customer
  message, asks the FastAPI engine for the best knowledge base match,
  resolves dynamic answer values (current prices, operating hours) from
  the database, applies conversation context, and returns the reply.
  Knowledge base changes are versioned here and pushed to the engine by
  `KnowledgeBaseSyncService`.
- **WhatsApp inbox**: a Livewire inbox that mirrors WhatsApp Web. The
  gateway relays events to Laravel; the panel receives them over a
  server-sent events channel with a polling fallback, so new messages,
  receipts and deletions appear without a refresh.

### backend-fastapi (Python, FastAPI)

A focused scoring service with one job: given a customer question, rank
the knowledge base and return the best match with its score.

- Preprocessing: case folding, slang and abbreviation normalization,
  Sastrawi stopword removal and stemming.
- Scoring: TF-IDF cosine similarity computed twice, once on word tokens
  and once on character n-grams, blended 0.5 and 0.5. The character
  channel keeps misspelled and shortened questions matchable.
- Decision rules: a result is confident when its score clears the
  configured threshold (default 0.24) and leads the runner-up by the
  configured margin (default 0.015). Both values are environment settings.
- State: the knowledge base lives in memory as a snapshot file synced
  from Laravel. `/knowledge-base/status` reports the entry count, the
  snapshot version and its age; a stale snapshot is visible, never silent.
- Every endpoint sits behind a shared-token middleware.

### backend-whatsapp (Node.js, Baileys)

The WhatsApp device owner. It connects with QR or pairing code, persists
the session in `baileys_auth/`, and relays traffic both ways:

- Inbound messages are forwarded to Laravel's `/api/chatbot/reply`; the
  reply is sent back to the customer.
- Outbound sends from the admin panel go through its token-protected
  HTTP endpoint.
- Device state, media handling, message interactions (reactions, pins,
  deletes) and the realtime event channel for the inbox each live in
  their own module, with a supervisor that restarts the gateway on
  failure.

### MySQL

The single source of truth: orders and their items, machines, services,
fees, promos, users and permissions, the knowledge base, and the full
WhatsApp conversation and message store that powers the inbox.

## Message flow (customer question)

1. A customer sends a WhatsApp message to the outlet number.
2. The gateway relays it to Laravel (`POST /api/chatbot/reply`).
3. Laravel normalizes the conversation context and asks FastAPI to score
   the question against the knowledge base snapshot.
4. FastAPI returns the best match, its score and whether it is confident.
5. Laravel resolves any dynamic values in the answer (prices, hours)
   from MySQL, stores both sides of the conversation, and replies.
6. The gateway delivers the answer on WhatsApp; the admin inbox shows
   the exchange in real time, badged as a chatbot message.

## Design choices worth knowing

- **The matching engine is stateless apart from its snapshot.** Laravel
  remains the only writer of knowledge data, which keeps FAQ editing,
  verification and versioning in one place.
- **Dynamic answers are resolved at answer time.** Prices and hours are
  never copied into FAQ text, so a price change in the panel is reflected
  in the next chatbot answer without re-editing any FAQ.
- **Confidence is a rule, not a hope.** Below the threshold or inside the
  margin, the bot does not guess; the conversation can be handed to
  staff, who answer from the same inbox.
- **Everything runs on one machine.** The launchers start MySQL, the
  engine, Laravel and the gateway in dependency order and shut them down
  the same way, because the target user is a single outlet operator, not
  a DevOps team.
