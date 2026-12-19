"""Splits bank/bank.json into small files so a request reads ~60 KB instead of 2.8 MB (the web host's disk I/O limit is tight).
Usage: python3 tools/shard_bank.py   (run from the project folder after build_bank.py)"""
import json, glob, os, random
b = json.load(open('bank/bank.json'))
for f in glob.glob('bank/s[0-9][0-9].json') + glob.glob('bank/finals.json'): os.remove(f)
cats = b['categories']; random.Random(7).shuffle(cats)
per = 100
for k in range(0, len(cats), per):
    json.dump(cats[k:k + per], open('bank/s%02d.json' % (k // per), 'w'), ensure_ascii=False, separators=(',', ':'))
json.dump(b['finals'], open('bank/finals.json', 'w'), ensure_ascii=False, separators=(',', ':'))
print(len(cats), 'categories in', (len(cats) + per - 1) // per, 'files;', len(b['finals']), 'finals')
