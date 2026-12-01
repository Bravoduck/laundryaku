# Eksperimen bobot x threshold untuk mesin cosine similarity LaundryAku.
# Berjalan OFFLINE: memuat main.py sebagai modul dan snapshot yang sama dengan
# produksi, lalu menghitung ulang skor dari komponen (word_cosine, char_cosine,
# attribute_consistency) untuk tiap kombinasi bobot. Kode produksi tidak diubah.
import importlib.util
import json
import os

BASE = r"C:\DATA\Skripsi\Laundryaku-Project\backend-fastapi"
os.chdir(BASE)

spec = importlib.util.spec_from_file_location("fa_main", os.path.join(BASE, "main.py"))
fa = importlib.util.module_from_spec(spec)
spec.loader.exec_module(fa)

loaded = fa.load_snapshot_from_disk()
kb = fa.knowledge_base
by_id = {row["id"]: row for row in kb}
print("rows loaded:", loaded)
print("margin constant:", fa.MINIMUM_SCORE_MARGIN)

with open(os.path.join(BASE, "experiment", "test_set.json"), encoding="utf-8") as fh:
    tests = json.load(fh)
print("test items:", len(tests))

# --- Pemeriksaan anti-sirkular: pertanyaan uji tidak boleh sama persis
# (setelah normalize_chat_text) dengan pertanyaan/alias mana pun di KB.
norm_set = set()
for row in kb:
    for phrase in [row["question"], *row.get("aliases", [])]:
        norm_set.add(fa.normalize_chat_text(phrase))
circular = [t["q"] for t in tests if fa.normalize_chat_text(t["q"]) in norm_set]
print("circular collisions:", circular)

MARGIN = fa.MINIMUM_SCORE_MARGIN
WEIGHTS = [1.0, 0.8, 0.7, 0.6, 0.5]
THRESHOLDS = [0.20, 0.25, 0.30, 0.35, 0.40, 0.45]

# Hitung komponen sekali per pertanyaan uji.
items = []
for t in tests:
    user_text = fa.preprocess(t["q"])
    comps = fa.similarity_components(user_text, "word_cosine", fa.normalize_chat_text(t["q"]))
    in_domain = fa.is_domain_query(t["q"])
    items.append({"t": t, "comps": comps, "in_domain": in_domain})


def predict(comps, in_domain, w, threshold):
    grouped = {}
    for idx, c in enumerate(comps):
        score = (w * c["word_cosine"] + (1.0 - w) * c["char_cosine"]) * c["attribute_consistency"]
        key = kb[idx]["canonical_key"]
        if key not in grouped or score > grouped[key][1]:
            grouped[key] = (idx, score)
    ranking = sorted(grouped.values(), key=lambda item: item[1], reverse=True)
    best_idx, score = ranking[0]
    margin = score - ranking[1][1] if len(ranking) > 1 else score
    confident = bool(in_domain and score >= threshold and margin >= MARGIN)
    return kb[best_idx]["id"], score, margin, confident


def is_correct_group(t, pred_id, confident):
    if t["expect"] is None:
        return not confident
    if not confident:
        return False
    return by_id[pred_id]["canonical_key"] == by_id[t["expect"]]["canonical_key"]


def is_correct_strict(t, pred_id, confident):
    if t["expect"] is None:
        return not confident
    return bool(confident and pred_id == t["expect"])


print("\n=== GRID AKURASI LEVEL GRUP INTENT (%) ===")
print("bobot_kata | " + " | ".join(f"T={t:.2f}" for t in THRESHOLDS))
grid = {}
for w in WEIGHTS:
    cells = []
    for th in THRESHOLDS:
        ok = 0
        for it in items:
            pred_id, _s, _m, conf = predict(it["comps"], it["in_domain"], w, th)
            if is_correct_group(it["t"], pred_id, conf):
                ok += 1
        grid[(w, th)] = ok
        cells.append(f"{ok / len(items) * 100:.0f}% ({ok})")
    print(f"w={w:.1f}     | " + " | ".join(cells))

best_cfg = max(grid, key=grid.get)
print("\nkonfigurasi terbaik (grup):", best_cfg, "=", grid[best_cfg], "/", len(items))
PROD_W = fa.WORD_WEIGHT
PROD_T = fa.DEFAULT_COSINE_THRESHOLD
print("konfigurasi produksi (dari .env):", (PROD_W, PROD_T), "=", grid[(PROD_W, PROD_T)], "/", len(items))
print("WORD_WEIGHT:", fa.WORD_WEIGHT, "| CHAR_WEIGHT:", fa.CHAR_WEIGHT, "| THRESHOLD:", fa.DEFAULT_COSINE_THRESHOLD)

# --- Detail konfigurasi produksi: per kategori + daftar kegagalan.
print(f"\n=== DETAIL PRODUKSI w={PROD_W} T={PROD_T} ===")
ok_strict = 0
ok_group = 0
per_cat = {}
failures = []
for it in items:
    t = it["t"]
    pred_id, score, margin, conf = predict(it["comps"], it["in_domain"], PROD_W, PROD_T)
    g = is_correct_group(t, pred_id, conf)
    s = is_correct_strict(t, pred_id, conf)
    ok_group += g
    ok_strict += s
    cat = t["cat"]
    per_cat.setdefault(cat, [0, 0])
    per_cat[cat][1] += 1
    per_cat[cat][0] += g
    if not g:
        failures.append({
            "q": t["q"], "cat": cat, "kind": t["kind"], "expect": t["expect"],
            "pred": pred_id, "score": round(score, 4), "margin": round(margin, 4),
            "confident": conf, "in_domain": it["in_domain"],
        })
print("akurasi grup:", ok_group, "/", len(items), f"= {ok_group / len(items) * 100:.1f}%")
print("akurasi id ketat:", ok_strict, "/", len(items), f"= {ok_strict / len(items) * 100:.1f}%")
for cat in sorted(per_cat):
    a, b = per_cat[cat]
    print(f"  {cat}: {a}/{b}")
print("\n--- KEGAGALAN (level grup) ---")
for f in failures:
    print(json.dumps(f, ensure_ascii=False))

results = {
    "grid_group": {f"w{w}_t{th}": grid[(w, th)] for (w, th) in grid},
    "best_config": {"w": best_cfg[0], "threshold": best_cfg[1], "correct": grid[best_cfg]},
    "production": {"w": PROD_W, "threshold": PROD_T, "correct_group": ok_group, "correct_strict": ok_strict},
    "per_category_group": {k: {"correct": v[0], "total": v[1]} for k, v in per_cat.items()},
    "failures_production": failures,
    "circular_collisions": circular,
    "margin_constant": MARGIN,
    "total_items": len(items),
}
with open(os.path.join(BASE, "experiment", "results_iter2.json"), "w", encoding="utf-8") as fh:
    json.dump(results, fh, ensure_ascii=False, indent=2)
print("\nresults_iter2.json written")
