#!/usr/bin/env python3
"""Count which labelled questions a live chat answers from knowledge.

  python3 scripts/chat_scope_check.py --base-url URL --dataset PATH [--dump FILE]
"""
import argparse, json, time, urllib.error, urllib.request


def ask(base, q):
    req = urllib.request.Request(base.rstrip("/") + "/api/chat", json.dumps({"message": q}).encode(),
                                 {"Content-Type": "application/json", "Accept": "application/json"})
    for attempt in range(4):
        try:
            with urllib.request.urlopen(req, timeout=60) as r:
                return json.load(r)
        except urllib.error.HTTPError as e:
            if e.code != 429 or attempt == 3:
                return {"error": e.code}
            time.sleep(int(e.headers.get("Retry-After") or 20))
        except OSError as e:
            return {"error": str(e)}


def main():
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument("--base-url", required=True)
    ap.add_argument("--dataset", required=True)
    ap.add_argument("--dump", help="write every response to this JSON file")
    ap.add_argument("--delay", type=float, default=3.0)
    a = ap.parse_args()
    with open(a.dataset) as f:
        cases = json.load(f)["cases"]
    answered, total, errors, rows = {}, {}, 0, []
    for c in cases:
        side = "in" if c["label"] == "in" else "out" if c["label"].startswith("out") else None
        if side is None:
            continue
        d = ask(a.base_url, c["q"])
        rows.append({**c, "response": d})
        if "error" in d:
            errors += 1
            print("ERROR", c["id"], d["error"])
        else:
            status = d.get("answer_status")
            # A refusal can still carry source=knowledge.
            got = status != "refused_unverified" and (status == "verified" or d.get("source") in ("knowledge", "multi-source"))
            total[side] = total.get(side, 0) + 1
            answered[side] = answered.get(side, 0) + got
            if got != (side == "in"):
                print("ANSWERED" if got else "REFUSED", c["id"], c["q"])
        time.sleep(a.delay)
    print(" ".join(f"{s}_answered={answered[s]}/{total[s]}" for s in sorted(total)), f"errors={errors}")
    if a.dump:
        with open(a.dump, "w") as f:
            json.dump(rows, f, ensure_ascii=False)
    if errors:
        raise SystemExit(1)  # a count with missing answers is not a measurement


if __name__ == "__main__":
    main()
