"""Development diagnostic only. Use independent, owner-labelled customer data for a thesis."""
import argparse
import json
import hashlib
import statistics
from datetime import datetime, timezone
from pathlib import Path
from time import perf_counter

import main


def evaluate(cases, method):
    items = []
    for case in cases:
        started = perf_counter()
        result = main.get_best_answer(main.Query(message=case['message'], method=method))
        expected = case['expected']
        accepted = result['is_confident']
        correct = result.get('canonical_key') == expected if expected is not None else not accepted
        items.append({**case, 'predicted': result.get('canonical_key'), 'accepted': accepted,
                      'correct': correct, 'score': round(result['score'], 5),
                      'margin': round(result.get('score_margin', 0), 5),
                      'path': result.get('resolution_path'), 'latency_ms': round((perf_counter() - started) * 1000, 2)})
    domain = [row for row in items if row['expected'] is not None]
    accepted = [row for row in items if row['accepted']]
    correct_accepted = [row for row in accepted if row['expected'] is not None and row['correct']]
    outside = [row for row in items if row['expected'] is None]
    latency = sorted(row['latency_ms'] for row in items)
    return {'method': method, 'samples': len(items),
            'domain_top1_accuracy': round(sum(row['correct'] for row in domain) / max(1, len(domain)), 4),
            'accepted_precision': round(len(correct_accepted) / max(1, len(accepted)), 4),
            'correct_answer_coverage': round(len(correct_accepted) / max(1, len(domain)), 4),
            'outside_false_accepts': sum(row['accepted'] for row in outside),
            'outside_samples': len(outside),
            'latency_median_ms': statistics.median(latency), 'latency_p95_ms': latency[int((len(latency) - 1) * 0.95)],
            'results': items}


def run():
    parser = argparse.ArgumentParser()
    parser.add_argument('--cases', type=Path, default=Path(__file__).with_name('evaluation') / 'cases.json')
    parser.add_argument('--output', type=Path, default=Path(__file__).with_name('evaluation') / 'report.json')
    args = parser.parse_args()
    count = main.load_snapshot_from_disk()
    if not count:
        raise SystemExit('No customer snapshot available. Export or sync FAQs first.')
    cases = json.loads(args.cases.read_text(encoding='utf-8-sig'))
    # Warm preprocessing equally for each method; report retrieval timing separately from cold indexing.
    for case in cases:
        main.preprocess(case['message'])
    reports = [evaluate(cases, method) for method in ('word_cosine', 'cosine', 'hybrid')]
    document = {'dataset_kind': 'synthetic_development_diagnostic_not_thesis_validation',
                'generated_at_utc': datetime.now(timezone.utc).isoformat(),
                'engine_sha256': hashlib.sha256(Path(main.__file__).read_bytes()).hexdigest(),
                'dataset_sha256': hashlib.sha256(args.cases.read_bytes()).hexdigest(),
                'knowledge_base_count': count, 'knowledge_base_version': main.knowledge_base_version,
                'threshold': main.DEFAULT_COSINE_THRESHOLD, 'minimum_margin': main.MINIMUM_SCORE_MARGIN,
                'methods': reports}
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(document, ensure_ascii=False, indent=2), encoding='utf-8')
    for report in reports:
        print(json.dumps({key: value for key, value in report.items() if key != 'results'}))
    print('Diagnostic saved to:', args.output)


if __name__ == '__main__':
    run()
