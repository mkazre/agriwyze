"""Draws everything into backend/public/img/art. Run: python art/build.py"""
import os, sys, re
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from scenes import *
from diagrams import D
import manual
out = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'backend', 'public', 'img', 'art'); os.makedirs(out, exist_ok=True)
def put(n, s):
    s = re.sub(r'(\d+\.\d)\d+', r'\1', s).replace(' />', '/>')
    open(os.path.join(out, n + '.svg'), 'w', encoding='utf-8', newline='\n').write(s)
for k in ALL:
    put(f'course-{k}', course(k))
    for th in TINT: put(f'{k}.{th}', lesson(k, th))
for k, s in D.items(): put(f'how-{k}', s)
for k, s in manual.ALL_.items(): put(k, s)
print(len(os.listdir(out)), sum(os.path.getsize(os.path.join(out, f)) for f in os.listdir(out)) // 1024, 'KB')
