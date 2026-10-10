import re
from pathlib import Path

text = Path(r"d:\Descargas\guia_prompts_cursor_claude_v2_texto.txt").read_text(encoding="utf-8")
slides = re.split(r"=== SLIDE \d+ ===\n", text)[1:]
out_path = Path(__file__).parent / "prompts-v2.md"
header = """# Prompts v2 (texto extraído del pptx)

> **Proyecto real:** Laravel 12 + Livewire (`guia-construccion-dentiflow-v2.md`). Estos prompts describen *qué* construir; adapta stack (Supabase → Eloquent/MySQL, Next → Livewire, etc.).

> Fuente: `referencia/guia_prompts_cursor_claude_v2.pptx` · octubre 2026

"""
parts = [header]
skip_prefixes = ("Guía de construcción", "DentiFlow (nombre provisional)")
for i, block in enumerate(slides, 1):
    lines = block.strip().split("\n")
    if not lines:
        continue
    has_prompt = any("prompt-" in l for l in lines) or (
        i == 5 and "Prompt 0" in block
    )
    if not has_prompt:
        continue
    parts.append(f"\n---\n\n## Diapositiva {i}\n\n")
    for line in lines:
        if any(line.startswith(p) for p in skip_prefixes) and len(line) < 80:
            continue
        if line.strip().isdigit() and len(line.strip()) <= 2:
            continue
        parts.append(line + "\n")
out_path.write_text("".join(parts), encoding="utf-8")
print(out_path, out_path.stat().st_size)
