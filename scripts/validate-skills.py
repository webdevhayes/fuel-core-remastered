#!/usr/bin/env python3
"""Validate repository skill discovery metadata and portable reference links."""
from pathlib import Path
import re
import sys
from urllib.parse import unquote, urlsplit

import yaml


def validate(root: Path) -> list[str]:
    errors = []
    skills = sorted(root.glob('.agents/skills/*/SKILL.md'))
    if not skills:
        return ['No repository skills found in .agents/skills.']
    names = set()
    for entry in skills:
        folder = entry.parent.resolve()
        text = entry.read_text(encoding='utf-8')
        match = re.match(r'\A---\n(.*?)\n---(?:\n|\Z)', text, re.S)
        if not match:
            errors.append(f'{entry}: missing YAML frontmatter')
            continue
        try:
            metadata = yaml.safe_load(match.group(1))
            if not isinstance(metadata, dict):
                raise ValueError('frontmatter must be a mapping')
            name = metadata.get('name')
            description = metadata.get('description')
            if not isinstance(name, str) or not re.fullmatch(r'[a-z0-9]+(?:-[a-z0-9]+)*', name) or len(name) > 64 or name != folder.name:
                errors.append(f'{entry}: invalid name or folder/name mismatch')
            if name in names:
                errors.append(f'{entry}: duplicate skill name')
            names.add(name)
            if not isinstance(description, str) or not description.strip() or len(description) > 1024:
                errors.append(f'{entry}: description must be 1-1024 characters')
            ui = folder / 'agents/openai.yaml'
            if ui.exists():
                config = yaml.safe_load(ui.read_text(encoding='utf-8'))
                if not isinstance(config, dict) or not isinstance(config.get('interface'), dict):
                    raise ValueError('openai.yaml must have an interface mapping')
                interface = config['interface']
                for field in ['display_name', 'short_description', 'default_prompt']:
                    if not isinstance(interface.get(field), str) or not interface[field].strip():
                        errors.append(f'{ui}: {field} must be a nonempty string')
                prompt = interface.get('default_prompt', '')
                if isinstance(name, str) and isinstance(prompt, str) and '$'+name not in prompt:
                    errors.append(f'{ui}: default_prompt must invoke ${name}')
        except (yaml.YAMLError, ValueError, TypeError) as error:
            errors.append(f'{entry}: invalid metadata: {error}')
        for document in folder.rglob('*.md'):
            for target in re.findall(r'\[[^\]\n]+\]\(([^\s)]+)\)', document.read_text(encoding='utf-8')):
                parsed = urlsplit(target.strip('<>'))
                if parsed.scheme or parsed.netloc or not parsed.path:
                    continue
                path = (document.parent / unquote(parsed.path)).resolve()
                if not path.is_relative_to(folder) or not path.is_file():
                    errors.append(f'{document}: missing or nonportable reference {target}')
    return errors


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else Path(__file__).resolve().parents[1]
    problems = validate(root)
    if problems:
        print('\n'.join(problems), file=sys.stderr)
        raise SystemExit(1)
    print('Repository skill metadata and reference links are valid.')
