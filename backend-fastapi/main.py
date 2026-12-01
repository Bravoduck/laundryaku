"""FAQ retrieval with explainable TF-IDF cosine; Laravel owns business data and permissions."""
import hashlib
import hmac
import json
import os
import re
import tempfile
import time
import unicodedata
from functools import lru_cache
from pathlib import Path
from threading import RLock
from typing import Any, Literal

from dotenv import load_dotenv
from fastapi import FastAPI, HTTPException, Request
from fastapi.responses import JSONResponse
from pydantic import BaseModel, Field
from Sastrawi.Stemmer.StemmerFactory import StemmerFactory
from Sastrawi.StopWordRemover.StopWordRemoverFactory import StopWordRemoverFactory
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.metrics.pairwise import cosine_similarity

load_dotenv(Path(__file__).with_name(".env"))
app = FastAPI(title="Laundryaku - TF-IDF Cosine Similarity", version="2.0.0")
DEFAULT_COSINE_THRESHOLD = float(os.getenv("COSINE_THRESHOLD", "0.24"))
MINIMUM_SCORE_MARGIN = float(os.getenv("COSINE_MINIMUM_MARGIN", "0.015"))
DEFAULT_METHOD = os.getenv("SIMILARITY_METHOD", "cosine")
WORD_WEIGHT = float(os.getenv("COSINE_WORD_WEIGHT", "0.5"))
CHAR_WEIGHT = 1.0 - WORD_WEIGHT
STALE_AFTER_SECONDS = int(os.getenv("KNOWLEDGE_BASE_STALE_AFTER_SECONDS", "86400"))
INTERNAL_API_TOKEN = os.getenv("LAUNDRYAKU_FASTAPI_TOKEN", "")
Method = Literal["cosine", "word_cosine", "hybrid"]


class Query(BaseModel):
    message: str = Field(min_length=1, max_length=2000)
    method: Method | None = None


class KnowledgeBaseRow(BaseModel):
    id: int | str | None = None
    question: str = Field(min_length=1, max_length=2000)
    answer: str = Field(min_length=1, max_length=10000)
    category: str | None = None
    keywords: list[str] = Field(default_factory=list, max_length=100)
    aliases: list[str] = Field(default_factory=list, max_length=50)
    canonical_key: str | None = None
    response_key: str | None = None
    is_active: bool = True
    is_public: bool = True


class KnowledgeBaseSyncPayload(BaseModel):
    data: list[KnowledgeBaseRow] = Field(max_length=10000)


@app.middleware("http")
async def protect_internal_api(request: Request, call_next):
    if request.url.path.startswith(("/knowledge-base", "/cosine-similarity")):
        if not INTERNAL_API_TOKEN:
            return JSONResponse({"detail": "Internal API token is not configured"}, status_code=503)
        if not hmac.compare_digest(request.headers.get("authorization", ""), "Bearer " + INTERNAL_API_TOKEN):
            return JSONResponse({"detail": "Unauthorized"}, status_code=401)
    return await call_next(request)


stopword = StopWordRemoverFactory().create_stop_word_remover()
stemmer = StemmerFactory().create_stemmer()
state_lock, preprocess_lock, sync_lock = RLock(), RLock(), RLock()
knowledge_base: list[dict[str, Any]] = []
knowledge_base_keyword_tokens: list[set[str]] = []
word_vectorizer = char_vectorizer = word_matrix = char_matrix = None
last_sync_at = 0.0
last_sync_source = "boot"
knowledge_base_version = ""
snapshot_path = Path(os.getenv("KNOWLEDGE_BASE_SNAPSHOT_PATH", str(Path(__file__).with_name("knowledge_base_snapshot.json"))))
if not snapshot_path.is_absolute():
    snapshot_path = Path(__file__).parent / snapshot_path

NORMALIZATION_MAP = {
    # --- Bawaan (40 entri) ---
    "brp": "berapa", "hrg": "harga", "tarf": "tarif", "gk": "tidak", "ga": "tidak",
    "gak": "tidak", "nggak": "tidak", "ngga": "tidak", "klo": "kalau", "kalo": "kalau",
    "utk": "untuk", "yg": "yang", "dmn": "dimana", "bka": "buka", "dmna": "dimana", "dr": "dari",
    "bsa": "bisa", "udh": "sudah", "sdh": "sudah", "anter": "antar", "pickup": "jemput",
    "laundrynya": "laundry", "londri": "laundry", "loundry": "laundry", "byr": "bayar",
    "pke": "pakai", "antrian": "antrean", "gosok": "setrika", "nyetrika": "setrika",
    "doang": "saja", "perkilo": "kiloan", "kilat": "express", "reg": "reguler",
    "nyuci": "cuci", "nyuciin": "cuci", "cuciin": "cuci", "sekilo": "kiloan",
    "berapaan": "berapa", "gimana": "bagaimana", "pake": "pakai", "tutupnya": "tutup",
    # --- Tambahan dari mas (20 entri) ---
    "brpa": "berapa", "hrga": "harga", "gmn": "bagaimana", "gmna": "bagaimana", "gimna": "bagaimana",
    "bgaimana": "bagaimana", "bgimna": "bagaimana", "kpn": "kapan", "kpan": "kapan",
    "bs": "bisa", "kagak": "tidak", "kaga": "tidak", "engga": "tidak",
    "tdak": "tidak", "gaa": "tidak", "tlg": "tolong", "tlong": "tolong",
    "sma": "sama", "sm": "sama", "smpe": "sampai", "smp": "sampai",
    # --- Riset tambahan: kata tanya (5) ---
    "ap": "apa", "pa": "apa", "sp": "siapa", "knp": "kenapa", "knpa": "kenapa",
    # --- Kata kerja (7) ---
    "ad": "ada", "mw": "mau", "jd": "jadi", "jdi": "jadi",
    "ambl": "ambil", "antr": "antar", "jmput": "jemput",
    # --- Kata sifat (6) ---
    "mrh": "murah", "mhl": "mahal", "cpt": "cepat",
    "lm": "lama", "bgs": "bagus", "brsh": "bersih",
    # --- Kata ganti (6) ---
    "sy": "saya", "saia": "saya", "km": "kamu", "kmu": "kamu",
    "kk": "kakak", "bg": "abang",
    # --- Waktu (6) ---
    "jm": "jam", "hr": "hari", "bsk": "besok",
    "skrg": "sekarang", "skrng": "sekarang", "nnt": "nanti",
    # --- Tempat & keterangan (2) ---
    "dkt": "dekat", "jg": "juga",
    # --- Kata hubung & partikel (16) ---
    "blm": "belum", "jgn": "jangan", "dgn": "dengan", "dg": "dengan",
    "untk": "untuk", "k": "ke", "yng": "yang", "dn": "dan",
    "atw": "atau", "spt": "seperti", "krn": "karena", "karna": "karena",
    "tp": "tapi", "aj": "saja", "aja": "saja", "cc": "cuci",
    "hsl": "hasil", "ilang": "hilang", "diantr": "diantar",
    "lokasiny": "lokasi", "cuciny": "cucian", "stts": "status", "brlaku": "berlaku",
    # Varian typo terbukti dari uji 30 Nov 2026
    "sptu": "sepatu", "udh": "sudah", "jdi": "jadi", "prmo": "promo",
}
DOMAIN_WORDS = set("laundry cuci cucian kiloan kg kilo reguler express setrika sepatu selimut bedcover bed cover karpet baju pakaian kain pewangi parfum noda luntur order antrean antri status promo diskon tarif harga layanan outlet kasir bayar pembayaran qris tunai transfer alamat lokasi buka tutup jemput antar kering pengering mesin helm tas boneka sprei handuk komplain keluhan garansi nota struk mukena sajadah jaket gorden jas batik minimum minimal stempel kupon pelanggan".split())
DOMAIN_WORDS.update({'petugas', 'parkir', 'cabang', 'sutra', 'wol', 'member', 'membership', 'langganan', 'kurir', 'aroma', 'deterjen', 'setrikaan'})
DOMAIN_WORDS.update({'sneakers', 'ongkos', 'rusak', 'hilang', 'ganti', 'patokan', 'jam', 'operasional', 'ready', 'washing', 'drying', 'ironing', 'pending', 'dryer', 'suhu'})
DOMAIN_WORDS.update({'biaya', 'tambahan', 'kontak', 'libur', 'jadwal'})
OUTSIDE_PHRASES = (
    "transfer file", "buka file", "file pdf", "harga tiket", "tiket bioskop", "resep masak",
    "resep nasi", "harga bitcoin", "harga saham", "cuci mobil", "cuci motor", "buat kode",
    "kerjakan tugas", "jawaban ujian", "ramalan cuaca", "jual pulsa",
)


def normalize_chat_text(text: str) -> str:
    text = unicodedata.normalize("NFKD", text.lower()).encode("ascii", "ignore").decode()
    text = re.sub(r"[^a-z0-9\s]", " ", text)
    tokens = [NORMALIZATION_MAP.get(token, token) for token in text.split()]
    # Indonesian "-nya" must be recognized before the domain gate, not only by stemming.
    # Limit removal to business vocabulary so unrelated words retain their meaning.
    tokens = [token[:-3] if token.endswith("nya") and token[:-3] in DOMAIN_WORDS else token
              for token in tokens]
    return re.sub(r"\bdimana\b", "di mana", " ".join(tokens))


@lru_cache(maxsize=4096)
def preprocess(text: str) -> str:
    # Split negations so stopword removal and stemming cannot erase their meaning.
    protected = {"tidak", "bukan", "tanpa", "belum", "jangan"}
    parts = re.split(r"\b(tidak|bukan|tanpa|belum|jangan)\b", normalize_chat_text(text))
    with preprocess_lock:
        parts = [part if part in protected else stemmer.stem(stopword.remove(part)) for part in parts]
    return re.sub(r"\s+", " ", " ".join(parts)).strip()


def normalize_keywords(raw_keywords: Any) -> list[str]:
    values = raw_keywords if isinstance(raw_keywords, list) else str(raw_keywords or "").split(",")
    return list(dict.fromkeys(str(value).strip() for value in values if str(value).strip()))


def normalize_row(row: dict[str, Any]) -> dict[str, Any]:
    question = str(row.get("question") or "").strip()
    return {
        "id": row.get("id") or hashlib.sha256(question.lower().encode()).hexdigest()[:16],
        "question": question, "answer": str(row.get("answer") or "").strip(),
        "category": str(row.get("category") or "").strip() or None,
        "keywords": normalize_keywords(row.get("keywords")),
        "aliases": normalize_keywords(row.get("aliases")),
        "canonical_key": str(row.get("canonical_key") or "").strip() or question.lower(),
        "response_key": row.get("response_key"),
    }


def deduplicate_knowledge_base(rows: list[dict[str, Any]]) -> list[dict[str, Any]]:
    unique = {}
    for row in rows:
        if not row.get("is_active", True) or not row.get("is_public", True):
            continue
        item = normalize_row(row)
        if item["question"] and item["answer"]:
            key = item["question"].lower()
            if key in unique and unique[key]["answer"] != item["answer"]:
                raise ValueError("Conflicting answers for the same question: " + item["question"])
            unique[key] = item
    return list(unique.values())


def build_document(row: dict[str, Any]) -> str:
    # Prices and long response text do not belong in the retrieval index.
    return preprocess(" ".join([
        row["question"], row["question"], " ".join(row.get("aliases", [])),
        " ".join(row.get("keywords", [])), str(row.get("category") or ""),
    ]))


def extract_keyword_tokens(row: dict[str, Any]) -> set[str]:
    return set(preprocess(" ".join(row.get("keywords", []))).split())


def prepare_state(rows: list[dict[str, Any]]) -> dict[str, Any]:
    prepared = deduplicate_knowledge_base(rows)
    documents = [build_document(row) for row in prepared]
    result = {"rows": prepared, "keywords": [extract_keyword_tokens(row) for row in prepared],
              "word_vectorizer": None, "char_vectorizer": None, "word_matrix": None, "char_matrix": None}
    if prepared and any(documents):
        result["word_vectorizer"] = TfidfVectorizer(ngram_range=(1, 2), token_pattern=r"(?u)\b\w+\b")
        result["char_vectorizer"] = TfidfVectorizer(analyzer="char_wb", ngram_range=(3, 5))
        result["word_matrix"] = result["word_vectorizer"].fit_transform(documents)
        result["char_matrix"] = result["char_vectorizer"].fit_transform(documents)
    result["version"] = hashlib.sha256(json.dumps(prepared, ensure_ascii=False, sort_keys=True).encode()).hexdigest()
    return result


def install_state(prepared: dict[str, Any], source: str, synced_at: float) -> int:
    global knowledge_base, knowledge_base_keyword_tokens, word_vectorizer, char_vectorizer
    global word_matrix, char_matrix, last_sync_at, last_sync_source, knowledge_base_version
    with state_lock:
        knowledge_base, knowledge_base_keyword_tokens = prepared["rows"], prepared["keywords"]
        word_vectorizer, char_vectorizer = prepared["word_vectorizer"], prepared["char_vectorizer"]
        word_matrix, char_matrix = prepared["word_matrix"], prepared["char_matrix"]
        last_sync_at, last_sync_source, knowledge_base_version = synced_at, source, prepared["version"]
    return len(prepared["rows"])


def rebuild_knowledge_base_state(rows: list[dict[str, Any]], source: str, synced_at: float | None = None) -> int:
    return install_state(prepare_state(rows), source, synced_at if synced_at is not None else time.time())


def persist_snapshot(rows: list[dict[str, Any]], synced_at: float) -> None:
    snapshot_path.parent.mkdir(parents=True, exist_ok=True)
    temporary_name = None
    try:
        with tempfile.NamedTemporaryFile(mode="w", encoding="utf-8", dir=snapshot_path.parent, delete=False, suffix=".tmp") as handle:
            temporary_name = handle.name
            json.dump({"data": rows, "synced_at": synced_at}, handle, ensure_ascii=False, indent=2)
            handle.flush()
            os.fsync(handle.fileno())
        os.replace(temporary_name, snapshot_path)
    finally:
        if temporary_name and os.path.exists(temporary_name):
            os.unlink(temporary_name)


def load_snapshot_from_disk() -> int:
    if not snapshot_path.exists():
        return 0
    try:
        payload = json.loads(snapshot_path.read_text(encoding="utf-8"))
        rows = payload.get("data", []) if isinstance(payload, dict) else payload
        if not isinstance(rows, list):
            return 0
        return rebuild_knowledge_base_state(rows, "disk_snapshot", payload.get("synced_at") if isinstance(payload, dict) else None)
    except (OSError, ValueError, TypeError) as exc:
        print(f"Snapshot tidak dapat dimuat: {exc}")
        return 0


def sync_age_seconds(synced_at: float) -> int | None:
    return max(int(time.time() - synced_at), 0) if synced_at > 0 else None


def is_stale(synced_at: float, data_count: int) -> bool:
    age = sync_age_seconds(synced_at)
    return data_count <= 0 or age is None or (STALE_AFTER_SECONDS > 0 and age > STALE_AFTER_SECONDS)


def build_status_payload() -> dict[str, Any]:
    with state_lock:
        count, synced_at, source = len(knowledge_base), last_sync_at, last_sync_source
        ready = all(value is not None for value in (word_vectorizer, char_vectorizer, word_matrix, char_matrix))
        version = knowledge_base_version
    return {
        "knowledge_base_status": "ready" if count and ready else "empty", "data_count": count,
        "last_sync_at": synced_at, "last_sync_source": source, "sync_age_seconds": sync_age_seconds(synced_at),
        "is_stale": is_stale(synced_at, count), "stale_after_seconds": STALE_AFTER_SECONDS,
        "threshold": DEFAULT_COSINE_THRESHOLD, "minimum_margin": MINIMUM_SCORE_MARGIN,
        "method": DEFAULT_METHOD, "word_weight": WORD_WEIGHT, "char_weight": CHAR_WEIGHT, "knowledge_base_version": version, "vectorizers_ready": ready,
    }


def keyword_overlap_score(user_tokens: set[str], keyword_tokens: set[str]) -> float:
    return len(user_tokens & keyword_tokens) / len(keyword_tokens) if keyword_tokens else 0.0


def perfume_preference(text: str) -> bool | None:
    if not re.search(r"\b(?:parfum|pewangi|wangi)\b", text):
        return None
    return not bool(re.search(r"\b(?:tanpa|tidak|jangan|bukan)\b(?:\s+\w+){0,3}\s+(?:parfum|pewangi|wangi)\b", text))


def service_attributes(text: str) -> set[str]:
    words = set(normalize_chat_text(text).split())
    attributes = words & {'express', 'reguler', 'setrika', 'sepatu', 'selimut', 'bedcover', 'sprei', 'karpet', 'helm', 'tas', 'stroller', 'boneka'}
    if re.search(r'\bbed\s+cover\b', text):
        attributes.add('bedcover')
    if 'sneakers' in words:
        attributes.add('sepatu')
    if re.search(r'\bdry\s+clean(?:ing)?\b', text):
        attributes.add('dry-cleaning')
    return attributes


def similarity_components(user_text: str, method: str, exact_message: str | None = None) -> list[dict[str, float]]:
    if word_vectorizer is None or char_vectorizer is None:
        return [{"score": 0.0, "word_cosine": 0.0, "char_cosine": 0.0, "keyword_overlap": 0.0} for _ in knowledge_base]
    word_scores = cosine_similarity(word_vectorizer.transform([user_text]), word_matrix).flatten()
    char_scores = cosine_similarity(char_vectorizer.transform([user_text]), char_matrix).flatten()
    preference = perfume_preference(user_text)
    requested_services = service_attributes(user_text)
    requested_statuses = set(user_text.split()) & {'ready', 'pending', 'washing', 'drying', 'ironing'}
    result = []
    for index, row in enumerate(knowledge_base):
        word, char = float(word_scores[index]), float(char_scores[index])
        keyword = keyword_overlap_score(set(user_text.split()), knowledge_base_keyword_tokens[index])
        def combine(word_score, char_score):
            return word_score if method == "word_cosine" else (0.6 * word_score + 0.25 * char_score + 0.15 * keyword if method == "hybrid" else WORD_WEIGHT * word_score + CHAR_WEIGHT * char_score)
        position = -1
        # An exact approved phrase should not be diluted by the FAQ's other aliases.
        # Non-exact queries retain document retrieval and its existing ambiguity checks.
        if exact_message:
            for variant_index, phrase in enumerate([row['question'], *row.get('aliases', [])]):
                if normalize_chat_text(phrase) == exact_message:
                    variant_text = preprocess(phrase)
                    variant_word = float(cosine_similarity(word_vectorizer.transform([user_text]), word_vectorizer.transform([variant_text]))[0, 0])
                    variant_char = float(cosine_similarity(char_vectorizer.transform([user_text]), char_vectorizer.transform([variant_text]))[0, 0])
                    if combine(variant_word, variant_char) > combine(word, char):
                        position, word, char = variant_index, variant_word, variant_char
                    break
        score = combine(word, char)
        other = perfume_preference(preprocess(row["question"]))
        # Opposite preferences are incompatible, even if their vocabulary overlaps.
        penalty = 0.0 if preference is not None and other is not None and preference != other else 1.0
        candidate_services = service_attributes(preprocess(row['question']))
        candidate_statuses = set(preprocess(row['question']).split()) & {'ready', 'pending', 'washing', 'drying', 'ironing'}
        if requested_statuses:
            if candidate_statuses and not (candidate_statuses & requested_statuses):
                penalty = 0.0
            elif not candidate_statuses:
                penalty *= 0.3
        if row['category'] in ('harga', 'layanan'):
            if candidate_services and not (requested_services & candidate_services):
                penalty *= 0.25
            elif requested_services and not candidate_services:
                penalty *= 0.55
        result.append({"score": score * penalty, "word_cosine": word, "char_cosine": char,
                       "keyword_overlap": keyword, "attribute_consistency": penalty, "raw_cosine": (WORD_WEIGHT * word + CHAR_WEIGHT * char),
                       "variant_index": position})
    return result


def _calculate_similarity_unlocked(user_text: str) -> list[float]:
    return [item["score"] for item in similarity_components(user_text, DEFAULT_METHOD)]


def calculate_similarity(user_text: str) -> list[float]:
    with state_lock:
        return _calculate_similarity_unlocked(user_text)


def is_domain_query(message: str) -> bool:
    text = normalize_chat_text(message)
    if any(re.search(r"\b" + re.escape(phrase) + r"\b", text) for phrase in OUTSIDE_PHRASES):
        return False
    # Public FAQ wording is authoritative too: e.g. "nomor admin" has no domain word.
    if text and any(text == normalize_chat_text(phrase)
                    for row in knowledge_base
                    for phrase in [row['question'], *row.get('aliases', [])]):
        return True
    if set(text.split()) & DOMAIN_WORDS:
        return True
    meaningful = set(preprocess(message).split()) - {"bisa", "apa", "bagaimana", "berapa", "ada", "saya", "mau"}
    return any(meaningful & tokens for tokens in knowledge_base_keyword_tokens)


def build_no_data_response() -> dict[str, Any]:
    return {
        "answer": "Informasi chatbot belum siap. Silakan hubungi kasir outlet.", "score": 0,
        "matched_question": None, "category": None, "is_confident": False, "top_matches": [],
        "resolution_path": "knowledge_base_empty", **build_status_payload(),
    }


@app.on_event("startup")
def load_knowledge_base_snapshot() -> None:
    print(f"Knowledge base snapshot: {load_snapshot_from_disk()} FAQ pelanggan.")


@app.post("/knowledge-base/sync")
def sync_knowledge_base(payload: KnowledgeBaseSyncPayload) -> dict[str, Any]:
    rows = [row.model_dump() for row in payload.data if row.is_active and row.is_public]
    try:
        with sync_lock:
            prepared = prepare_state(rows)
            synced_at = time.time()
            # Persist first: a failed write must leave the previous model usable.
            persist_snapshot(prepared["rows"], synced_at)
            install_state(prepared, "laravel_push", synced_at)
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc
    except OSError as exc:
        raise HTTPException(status_code=503, detail="Snapshot persistence failed; previous model retained") from exc
    return {"status": "success", **build_status_payload()}


@app.get("/knowledge-base/status")
def knowledge_base_status() -> dict[str, Any]:
    return {"status": "success", **build_status_payload()}


@app.post("/cosine-similarity")
def get_best_answer(query: Query) -> dict[str, Any]:
    started = time.perf_counter()
    user_text = preprocess(query.message)
    method = query.method or DEFAULT_METHOD
    if method not in ("cosine", "word_cosine", "hybrid"):
        method = "cosine"
    with state_lock:
        if not knowledge_base:
            return build_no_data_response()
        components = similarity_components(user_text, method, normalize_chat_text(query.message))
        # Variants of one FAQ must not compete in the ambiguity margin.
        grouped: dict[str, tuple[int, float]] = {}
        for index, item in enumerate(components):
            key = knowledge_base[index]["canonical_key"]
            if key not in grouped or item["score"] > grouped[key][1]:
                grouped[key] = (index, item["score"])
        ranking = sorted(grouped.values(), key=lambda item: item[1], reverse=True)
        best_index, score = ranking[0]
        best = knowledge_base[best_index]
        margin = score - ranking[1][1] if len(ranking) > 1 else score
        in_domain = bool(user_text) and is_domain_query(query.message)
        confident = in_domain and score >= DEFAULT_COSINE_THRESHOLD and margin >= MINIMUM_SCORE_MARGIN
        path = "matched" if confident else ("out_of_domain" if not in_domain else "ambiguous" if score >= DEFAULT_COSINE_THRESHOLD else "low_similarity")
        matches = [
            {"id": knowledge_base[index]["id"], "canonical_key": knowledge_base[index]["canonical_key"],
             "question": knowledge_base[index]["question"], "category": knowledge_base[index]["category"],
             **{key: round(value, 6) for key, value in components[index].items()}}
            for index, _ in ranking[:3]
        ]
        return {
            **build_status_payload(), "method": method,
            "answer": best["answer"] if confident else "Boleh diperjelas layanan atau kebutuhan laundry yang dimaksud?",
            "score": score, "score_components": components[best_index], "score_margin": margin,
            "matched_id": best["id"], "canonical_key": best["canonical_key"], "response_key": best["response_key"],
            "matched_question": best["question"], "category": best["category"], "is_confident": confident,
            "resolution_path": path, "top_matches": matches, "preprocessed_message": user_text,
            "processing_ms": round((time.perf_counter() - started) * 1000, 2),
        }


@app.get("/")
def root() -> dict[str, Any]:
    return {"status": "Laundryaku cosine similarity API", "ready": bool(knowledge_base), "version": app.version}
