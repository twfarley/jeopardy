#!/usr/bin/env python3
"""Builds bank/bank.json from the jwolle1 J! Archive TSV (https://github.com/jwolle1/jeopardy_clue_dataset).
usage: build_bank.py combined_season1-42.tsv [out.json]"""
import csv, json, random, re, sys, collections
src = sys.argv[1]; out = sys.argv[2] if len(sys.argv) > 2 else 'bank/bank.json'
random.seed(26)
BAD = re.compile(r"^here'?s\b|^here (is|are|you go|he is|she is)\b|highlighted here|\b(this|these|that|those)\b[^.]{0,40}\bhere\b|\bat (left|right)\b|\b(shown|seen|pictured) (here|above|below)\b|seen here|heard here|shown here|played here|audio|video|clue crew|on screen|this picture|pictured|photo|image|logo|\bmap\b|drawing|\[|\]|\bsee (the|this)|\bwatch\b.*\bclip\b|\bclip\b|sketch|cartoon shown", re.I)
rows = csv.reader(open(src, encoding='utf-8', errors='replace'), delimiter='\t', quoting=csv.QUOTE_NONE)
hdr = next(rows)
ix = {k: i for i, k in enumerate(hdr)}
def unesc(s): return s.replace('\\"', '"').replace('\\\\', '\\').strip()
cats = collections.defaultdict(list); finals = []
for r in rows:
    if len(r) < len(hdr): continue
    try: rd = int(r[ix['round']]); val = int(r[ix['clue_value']]); dd = int(r[ix['daily_double_value']] or 0)
    except ValueError: continue
    year = int((r[ix['air_date']] or '0')[:4] or 0)
    if year < 2005: continue
    clue = unesc(r[ix['answer']]); ans = unesc(r[ix['question']]); title = unesc(r[ix['category']]); com = r[ix['comments']].strip()
    if not clue or not ans or BAD.search(clue) or BAD.search(ans): continue
    if len(clue) < 25 or len(clue) > 230 or len(ans) > 70: continue
    if rd == 3:
        if not com and len(title) <= 40: finals.append({'t': title.title(), 'c': clue, 'a': ans, 'y': year})
        continue
    if rd not in (1, 2): continue
    cats[(r[ix['air_date']], rd, title, bool(com))].append((val, dd, clue, ans, year))
bank = []; per_title = collections.Counter()
keys = list(cats); random.shuffle(keys)
for k in keys:
    air, rd, title, com = k; it = cats[k]
    if com or len(it) != 5 or any(x[1] for x in it) or len(title) > 38 or len(title) < 3: continue
    vals = [x[0] for x in it]
    if len(set(vals)) != 5: continue
    it.sort(key=lambda x: x[0])
    t = title.title() if title.isupper() else title
    if per_title[t.lower()] >= 2: continue
    per_title[t.lower()] += 1
    bank.append({'t': t, 'y': it[0][4], 'c': [[x[2], x[3]] for x in it]})
    if len(bank) >= 4500: break
random.shuffle(finals); finals = finals[:700]
for i, b in enumerate(bank): b['i'] = i
json.dump({'categories': bank, 'finals': finals}, open(out, 'w'), ensure_ascii=False, separators=(',', ':'))
print(len(bank), 'categories,', len(finals), 'finals')
