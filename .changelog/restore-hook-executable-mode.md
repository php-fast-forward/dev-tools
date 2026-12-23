---
category: fixed
type: patch
issue: 413
---

Detect missing Unix executable permissions on unchanged regular Git hooks in check mode and restore them during synchronization, preserving preview and no-overwrite behavior.
