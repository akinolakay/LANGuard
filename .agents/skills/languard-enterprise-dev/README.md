# LANGuard Enterprise™ Codex Skill

This package contains a reusable Codex skill for implementing and maintaining LANGuard Enterprise™.

## Install in a project

Copy the `languard-enterprise-dev` folder into the repository:

```text
<repository>/
└── .agents/
    └── skills/
        └── languard-enterprise-dev/
            ├── SKILL.md
            └── references/
                ├── architecture-baseline.md
                ├── implementation-roadmap.md
                └── definition-of-done.md
```

Codex can then discover the skill from the repository's `.agents/skills/` directory. If your Codex environment uses a different configured skills location, place the folder there instead.

## Invoke in Codex

Use the skill explicitly in a task, for example:

```text
Use $languard-enterprise-dev.

Inspect this repository first. Report what is actually present, what is working,
what is incomplete, and the smallest useful next implementation step.
Do not create new architecture documents. Do not modify files until the
reconnaissance is complete.
```

For implementation:

```text
Use $languard-enterprise-dev.

Implement the next verified milestone for LANGuard. Work in a small vertical
slice, preserve existing changes, add tests, run the relevant checks, and
report exact evidence. Do not claim untested work is complete.
```

## Important

The skill captures the approved product baseline and working rules. It does not contain the full text of the previously authored PRD, TDS, DAD, ERD, or schema register. Keep those source documents in the repository if Codex needs to consult their complete contents.

This skill does not claim that LANGuard has already been implemented. It guides Codex to inspect the repository and build the actual software incrementally.
