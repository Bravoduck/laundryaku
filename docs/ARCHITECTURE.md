# LaundryAku Architecture

LaundryAku runs as three services on a single machine. Each service owns one
concern: Laravel owns the data and the business rules, the FastAPI service
scores text similarity, and the Node.js gateway owns the WhatsApp connection.
This document describes the components, the data flow between them, and the
design decisions behind the split.

## System overview

```mermaid
flowchart TD
    A[Customer on WhatsApp] --> B[backend-whatsapp<br/>Baileys gateway, port 3001]
    B -->|POST /api/chatbot/reply| C[backend-laravel<br/>Laravel 12 + Filament, port 8000]
    C -->|POST /cosine-similarity| D[backend-fastapi<br/>FastAPI + Sastrawi, port 8001]
    C --> E[(MySQL, port 3306)]
    D --> F[Knowledge base snapshot<br/>synced from Laravel]
    C -->|Outbound messages| B
```

| Component | Stack | Port | Owns |
| --- | --- | --- | --- |
| backend-laravel | PHP 8.2, Laravel 12, Filament 3, Livewire | 8000 | Admin panel, orders, chatbot orchestration, WhatsApp inbox |
| backend-fastapi | Python, FastAPI, scikit-learn, Sastrawi | 8001 | Knowledge base matching and scoring |
| backend-whatsapp | Node.js, Baileys | 3001 | WhatsApp device session, message relay, outbound delivery |
| MySQL | MySQL (XAMPP) | 3306 | All persistent data |

## Components

### Laravel application

The core of the system and its only writer of business data.

- **Admin panel (Filament).** Dashboard, orders, machines, payments, master
  data and staff management, guarded by role based policies. Owner and staff
  accounts carry a granular permission set; destructive master data actions
  and the staff management page are owner only, and staff actions are
  audited.
- **Chatbot orchestration.** `LaundryChatbotService` receives each customer
  message, requests a knowledge base match from the matching engine,
  resolves dynamic answer values such as current prices and operating hours
  from the database, applies conversation context, and returns the reply.
- **Knowledge base management.** FAQ entries are edited and verified in the
  panel, versioned, and pushed to the matching engine by
  `KnowledgeBaseSyncService`. Only active, public and owner verified entries
  are served to customers.
- **WhatsApp inbox.** A Livewire inbox in the style of WhatsApp Web. The
  gateway relays message events to Laravel, and the panel consumes them over
  a server-sent events channel with a polling fallback, so incoming
  messages, delivery receipts and deletions appear without a refresh.

### Matching engine (FastAPI)

A focused scoring service with a single responsibility: given a customer
question, rank the knowledge base and return the best match with its score.

- **Preprocessing.** Case folding, slang and abbreviation normalization,
  Sastrawi stopword removal and stemming.
- **Scoring.** TF-IDF cosine similarity computed on two channels, word
  tokens and character n-grams, blended with configurable weights (0.5 and
  0.5 by default). The character channel keeps misspelled and shortened
  questions matchable.
- **Decision rules.** A result counts as confident when its score clears the
  configured threshold (default 0.24) and leads the runner-up by the
  configured margin (default 0.015). Both values are environment settings,
  tuned against the evaluation suites in `backend-fastapi/evaluation`.
- **State.** The knowledge base is held in memory, loaded from a snapshot
  file synced from Laravel. `GET /knowledge-base/status` reports the entry
  count, the snapshot version and its age, so a stale snapshot is visible
  rather than silent.
- **Access.** Every endpoint sits behind a shared token middleware.

### WhatsApp gateway (Node.js)

The owner of the WhatsApp device connection.

- Connects with a QR code or pairing code from the admin panel and persists
  the session in `baileys_auth/`, which is never committed to version
  control.
- Relays inbound messages to Laravel and delivers the replies, and exposes
  a token protected HTTP endpoint for outbound messages sent from the
  panel.
- Device state, media handling, message interactions and the realtime
  event channel each live in a dedicated module, supervised by a process
  supervisor that restarts the gateway on failure.

### MySQL

The single source of truth: orders and order items, machines, services,
additional fees, promos, users and permissions, the knowledge base, and the
complete WhatsApp conversation and message store that backs the inbox.

## Request flow: one customer question

1. A customer sends a WhatsApp message to the outlet number.
2. The gateway relays it to Laravel (`POST /api/chatbot/reply`).
3. Laravel asks the matching engine to score the question against the
   knowledge base snapshot.
4. The engine returns the best match, its score and a confidence flag.
5. Laravel resolves any dynamic values in the answer from MySQL, stores
   both sides of the conversation, and returns the reply.
6. The gateway delivers the answer on WhatsApp. The admin inbox shows the
   exchange in real time, badged as a chatbot message.

## Design decisions

- **One writer for knowledge data.** The matching engine never edits the
  knowledge base; it only scores a snapshot. Editing, verification and
  versioning stay in Laravel, which keeps the FAQ workflow in one place.
- **Dynamic answers are resolved at answer time.** Prices and operating
  hours are never copied into FAQ text, so a change in the panel is
  reflected in the next chatbot answer with no FAQ edits.
- **Confidence is a rule, not a hope.** Below the threshold or inside the
  margin, the bot does not guess. The conversation can be handed over to
  staff, who answer from the same inbox.
- **Local first.** The launchers start MySQL, the matching engine, Laravel
  and the gateway in dependency order and stop them the same way, because
  the operator is a single outlet, not a platform team.
- **Secrets stay out of the tree.** Inter-service tokens are configured per
  service through `.env` files, and sessions, dependency folders and
  database exports are excluded by the root `.gitignore`.
