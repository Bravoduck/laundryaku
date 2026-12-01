# LaundryAku

A laundry management system with a WhatsApp chatbot that answers customers on its own. LaundryAku combines an admin panel for the outlet (orders, machines, pricing, staff) with a customer-facing chatbot that matches questions to a curated knowledge base using cosine similarity over TF-IDF, with Indonesian text preprocessing powered by Sastrawi.

The system is built as three cooperating services: a Laravel application that runs the admin panel and orchestrates the chatbot, a FastAPI service that scores question similarity, and a Node.js WhatsApp gateway based on Baileys. All three run locally on one machine and are started together by a single launcher.

## Architecture

```mermaid
flowchart TD
    A[Customer on WhatsApp] --> B[backend-whatsapp<br/>Baileys gateway, port 3001]
    B -->|POST /api/chatbot/reply| C[backend-laravel<br/>Laravel 12 + Filament, port 8000]
    C -->|POST /cosine-similarity| D[backend-fastapi<br/>FastAPI + Sastrawi, port 8001]
    C --> E[(MySQL<br/>port 3306)]
    D --> F[Knowledge base snapshot<br/>synced from Laravel]
    C -->|outbound messages| B
```

| Service | Stack | Port | Responsibility |
| --- | --- | --- | --- |
| backend-laravel | PHP 8.2, Laravel 12, Filament 3, Livewire | 8000 | Admin panel, order operations, chatbot orchestration, WhatsApp inbox |
| backend-fastapi | Python, FastAPI, scikit-learn, Sastrawi | 8001 | Question matching: TF-IDF cosine similarity with threshold and margin rules |
| backend-whatsapp | Node.js, Baileys | 3001 | WhatsApp device connection (QR or pairing code), message relay, outbound sending |
| MySQL | MySQL (XAMPP) | 3306 | Orders, machines, services, promos, knowledge base, chat transcripts |

## Features

### Admin panel (Filament)

- **Dashboard**: operational overview with insight widgets.
- **WhatsApp inbox**: a WhatsApp Web style inbox inside the admin panel. Two-way chats in real time (server-sent events with a polling fallback), media and voice notes with a waveform player, stickers and GIFs, quoted replies, message pinning, soft delete with an owner-visible audit trail, quick replies, and per-message sender badges (chatbot, staff, owner).
- **WhatsApp device management**: connect, reconnect and log out the outlet's WhatsApp number from the panel by QR or pairing code. No terminal needed.
- **Chatbot**: a knowledge base manager (questions, answers, categories, keywords, aliases, dynamic answer sources for prices and other live values), a built-in chatbot tester, and one-click FAQ synchronization to the matching engine. Only active, public, owner-verified entries are served.
- **Operations**: laundry machines with live status, orders with queue management, manual payments and payment corrections with a full audit trail.
- **Master data**: services and pricing, additional fees, promos, outlet settings (profile, operating hours, payment account), and staff management.
- **Roles and permissions**: owner and staff accounts with a granular permission set across dashboard, chatbot, master data and operations. Master data deletion and the staff management page are owner-only, and staff actions are audited.

### Chatbot matching engine

- Indonesian preprocessing with Sastrawi stemming and stopword removal, plus normalization for slang, abbreviations and typos, and a curated alias layer per FAQ.
- Similarity blends word-level and character n-gram TF-IDF cosine scores (0.5 and 0.5 by default), so short or misspelled questions still match.
- A match is served only when it clears a confidence threshold (0.24 by default) and beats the runner-up by a minimum margin; otherwise the bot falls back gracefully and the conversation can be handed to staff.
- Dynamic answers: prices, operating hours and other changing values are resolved from the database at answer time, never baked into FAQ text.
- The knowledge base is versioned in Laravel and synced to the engine as a snapshot; the engine reports its status (entry count, version, staleness) on a dedicated endpoint.

## Getting started

### Prerequisites

- PHP 8.2 with Composer
- Node.js 20 or newer with npm
- Python 3.11 or newer
- MySQL (XAMPP on Windows works out of the box)

### 1. Database

Create a MySQL database named `laundryaku`. The schema and demo data come from migrations and seeders; no SQL dump is required.

### 2. Laravel backend (admin panel and API)

```bash
cd backend-laravel
cp .env.example .env
php artisan key:generate
composer install
npm install
php artisan migrate --seed
php artisan serve --host 127.0.0.1 --port 8000
```

Open http://127.0.0.1:8000/admin and sign in with a seeded account:

| Role | Email | Password |
| --- | --- | --- |
| Owner | admin@laundryaku.test | password |
| Staff | staff@laundryaku.test | password |

Change these before any real deployment.

### 3. FastAPI matching engine

```bash
cd backend-fastapi
cp .env.example .env
python -m venv venv
venv\Scripts\activate        # Windows
pip install -r requirements.txt
python -m uvicorn main:app --host 127.0.0.1 --port 8001
```

Set the same `LAUNDRYAKU_FASTAPI_TOKEN` value in the Laravel and FastAPI `.env` files; the engine rejects unauthenticated calls. The repository ships a three-entry sample snapshot so the engine runs immediately; sync the real knowledge base from the admin panel (Chatbot, Knowledge Base, Sync FAQ) once Laravel is up.

### 4. WhatsApp gateway

```bash
cd backend-whatsapp
cp .env.example .env
npm install
node index.js
```

Set `OUTBOUND_API_TOKEN` and `LAUNDRYAKU_BRIDGE_TOKEN` to match the Laravel configuration. Then connect the outlet number from the admin panel (WhatsApp, Connect) by scanning the QR code. The session is stored locally in `baileys_auth/` and is never committed.

### One-click launchers (Windows)

`run-all.bat` checks and starts MySQL, FastAPI, Laravel and the WhatsApp gateway, then opens the admin panel. `stop-all.bat` shuts the services down. Per-service launchers (`start-laravel.bat`, `start-fastapi.bat`, `start-whatsapp.bat`) are included as well.

## Key endpoints

| Endpoint | Service | Purpose |
| --- | --- | --- |
| `GET /admin` | Laravel | Admin panel |
| `POST /api/chatbot/reply` | Laravel | Process one incoming customer message |
| `POST /cosine-similarity` | FastAPI | Score a question against the knowledge base |
| `POST /knowledge-base/sync` | FastAPI | Replace the engine's snapshot with a new one |
| `GET /knowledge-base/status` | FastAPI | Entry count, version and staleness of the snapshot |
| `POST /send-message` | WhatsApp gateway | Send an outbound WhatsApp message |

Internal endpoints are protected by shared tokens configured per service; see each `.env.example`.

## Testing

- Laravel: 40 PHPUnit test files under `backend-laravel/tests` (run `php artisan test`).
- FastAPI: pytest suites under `backend-fastapi/tests` covering the API contract and the similarity engine.
- WhatsApp gateway: Node test suites under `backend-whatsapp/tests` covering the device handler, inbox relay, interactions, media and the realtime channel.
- `scripts/` holds the browser and HTTP QA harnesses used during development, plus the local service launcher scripts.

## Project structure

```
.
├── backend-laravel/    Admin panel, API and chatbot orchestration
├── backend-fastapi/    Cosine similarity matching engine
├── backend-whatsapp/   Baileys WhatsApp gateway
├── docs/               Operational and design notes
├── scripts/            QA harnesses and local service launchers
├── run-all.bat         Start every service (Windows)
└── stop-all.bat        Stop every service (Windows)
```

See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) for the design notes.

## Security notes

- Inter-service calls are authenticated with shared tokens set through `.env` files; the examples in this repository contain placeholders only.
- The WhatsApp session (`baileys_auth/`), all `.env` files, dependency folders and database exports are excluded from version control by the root `.gitignore`.
- The knowledge base data itself lives in MySQL and is managed from the admin panel; this repository ships only small sample entries so the services can start.

## License

Released under the MIT License. See [LICENSE](LICENSE).
