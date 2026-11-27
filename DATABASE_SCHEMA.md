# WebLingo Database Schema (MySQL)

This document describes the MySQL schema used by WebLingo, the primary/foreign
keys for each table, and how the tables join together.

## Engine & conventions

- Database: MySQL 8+ / MariaDB 10.5+ (Hostinger compatible).
- ORM: Drizzle ORM (`drizzle-orm/mysql2`).
- All primary keys are `INT UNSIGNED AUTO_INCREMENT`.
- Foreign keys use `ON DELETE CASCADE` unless noted (`SET NULL` for optional
  references such as `translations.reviewed_by`, `translation_jobs.page_id`,
  `audit_events.user_id`/`project_id`).
- Timestamps are stored in UTC (`created_at`, `updated_at`).
- JSON columns store arrays/objects (`target_languages`, `domain_whitelist`,
  `details`).

## Tables

### 1. `users`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `email` | VARCHAR(255) UNIQUE | |
| `password_hash` | TEXT | scrypt salt:hash |
| `full_name` | VARCHAR(255) | |
| `role` | VARCHAR(50) | owner/editor/reviewer |
| `created_at` | TIMESTAMP | |
| `updated_at` | TIMESTAMP | |

### 2. `projects`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `user_id` | INT UNSIGNED FK -> users.id | CASCADE |
| `name` | VARCHAR(255) | |
| `base_url` | TEXT | |
| `source_language` | VARCHAR(10) | default en |
| `target_languages` | JSON | string[] |
| `is_auto_publish` | BOOLEAN | |
| `api_key` | VARCHAR(64) UNIQUE | widget key |
| `created_at` | TIMESTAMP | |
| `updated_at` | TIMESTAMP | |

### 3. `project_domains`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `project_id` | INT UNSIGNED FK -> projects.id | CASCADE |
| `domain` | VARCHAR(255) | |
| `is_verified` | BOOLEAN | |
| `created_at` | TIMESTAMP | |
Unique: (`project_id`, `domain`).

### 4. `supported_languages`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `code` | VARCHAR(10) UNIQUE | |
| `name` | VARCHAR(100) | |
| `native_name` | VARCHAR(100) | |
| `is_rtl` | BOOLEAN | |
| `is_installed` | BOOLEAN | |
| `created_at` | TIMESTAMP | |

### 5. `pages`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `project_id` | INT UNSIGNED FK -> projects.id | CASCADE |
| `url_path` | VARCHAR(500) | |
| `title` | VARCHAR(255) | |
| `extraction_status` | VARCHAR(50) | pending/extracted/failed |
| `translation_status` | VARCHAR(50) | untranslated/partial/translated |
| `string_count` | INT UNSIGNED | |
| `last_extracted_at` | TIMESTAMP NULL | |
| `created_at` | TIMESTAMP | |
| `updated_at` | TIMESTAMP | |
Unique: (`project_id`, `url_path`).

### 6. `source_strings`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `project_id` | INT UNSIGNED FK -> projects.id | CASCADE |
| `content_hash` | VARCHAR(64) | SHA-256 of trimmed text |
| `source_text` | MEDIUMTEXT | |
| `word_count` | INT UNSIGNED | |
| `context_hint` | VARCHAR(100) NULL | |
| `created_at` | TIMESTAMP | |
Unique: (`project_id`, `content_hash`).

### 7. `page_strings` (junction: pages <-> source_strings)
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `page_id` | INT UNSIGNED FK -> pages.id | CASCADE |
| `string_id` | INT UNSIGNED FK -> source_strings.id | CASCADE |
| `dom_selector` | TEXT NULL | |
| `occurrence_index` | INT UNSIGNED | |
| `created_at` | TIMESTAMP | |

### 8. `translations`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `string_id` | INT UNSIGNED FK -> source_strings.id | CASCADE |
| `target_language` | VARCHAR(10) | |
| `translated_text` | MEDIUMTEXT | |
| `status` | VARCHAR(50) | draft/approved/rejected/failed |
| `model_version` | VARCHAR(50) | |
| `is_reviewed` | BOOLEAN | |
| `reviewed_by` | INT UNSIGNED NULL FK -> users.id | SET NULL |
| `reviewed_at` | TIMESTAMP NULL | |
| `created_at` | TIMESTAMP | |
| `updated_at` | TIMESTAMP | |
Unique: (`string_id`, `target_language`).

### 9. `translation_jobs`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `project_id` | INT UNSIGNED FK -> projects.id | CASCADE |
| `page_id` | INT UNSIGNED NULL FK -> pages.id | SET NULL |
| `target_language` | VARCHAR(10) | |
| `status` | VARCHAR(50) | pending/in_progress/completed/failed/completed_with_errors |
| `total_strings` | INT UNSIGNED | |
| `completed_strings` | INT UNSIGNED | |
| `error_message` | TEXT NULL | |
| `created_at` | TIMESTAMP | |
| `updated_at` | TIMESTAMP | |

### 10. `glossary_entries`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `project_id` | INT UNSIGNED FK -> projects.id | CASCADE |
| `source_term` | VARCHAR(255) | |
| `target_term` | VARCHAR(255) | |
| `target_language` | VARCHAR(10) | |
| `notes` | TEXT NULL | |
| `created_at` | TIMESTAMP | |
Unique: (`project_id`, `source_term`, `target_language`).

### 11. `installation_tokens`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `project_id` | INT UNSIGNED FK -> projects.id | CASCADE |
| `token` | VARCHAR(64) UNIQUE | |
| `domain_whitelist` | JSON | string[] |
| `is_active` | BOOLEAN | |
| `expires_at` | TIMESTAMP NULL | |
| `created_at` | TIMESTAMP | |

### 12. `audit_events`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `user_id` | INT UNSIGNED NULL FK -> users.id | SET NULL |
| `project_id` | INT UNSIGNED NULL FK -> projects.id | CASCADE |
| `event_type` | VARCHAR(100) | |
| `details` | JSON | |
| `ip_address` | VARCHAR(45) NULL | |
| `created_at` | TIMESTAMP | |

### 13. `user_translation_memory`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `user_id` | INT UNSIGNED FK -> users.id | CASCADE |
| `source_hash` | VARCHAR(64) | |
| `source_lang` | VARCHAR(10) | |
| `target_lang` | VARCHAR(10) | |
| `source_text` | TEXT | |
| `translated_text` | TEXT | |
| `created_at` | TIMESTAMP | |
Unique: (`user_id`, `source_hash`, `source_lang`, `target_lang`).

### 14. `shared_translation_memory`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `source_hash` | VARCHAR(64) | |
| `source_lang` | VARCHAR(10) | |
| `target_lang` | VARCHAR(10) | |
| `source_text` | TEXT | |
| `translated_text` | TEXT | |
| `created_at` | TIMESTAMP | |
Unique: (`source_hash`, `source_lang`, `target_lang`).

### 15. `usage_statistics`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | INT UNSIGNED PK | |
| `project_id` | INT UNSIGNED FK -> projects.id | CASCADE |
| `date` | VARCHAR(10) | YYYY-MM-DD |
| `page_views` | INT UNSIGNED | |
| `translated_chars` | INT UNSIGNED | |
| `widget_requests` | INT UNSIGNED | |
| `created_at` | TIMESTAMP | |
Unique: (`project_id`, `date`).

## Join relationships

### Core ownership chain
- `users.id` -> `projects.user_id`
- `projects.id` -> `project_domains.project_id`
- `projects.id` -> `pages.project_id`
- `projects.id` -> `source_strings.project_id`
- `projects.id` -> `translation_jobs.project_id`
- `projects.id` -> `glossary_entries.project_id`
- `projects.id` -> `installation_tokens.project_id`
- `projects.id` -> `audit_events.project_id` (nullable)
- `projects.id` -> `usage_statistics.project_id`

### Content extraction chain
- `pages.id` -> `page_strings.page_id`
- `source_strings.id` -> `page_strings.string_id`
- `pages.id` -> `translation_jobs.page_id` (nullable)

### Translation chain
- `source_strings.id` -> `translations.string_id`
- `users.id` -> `translations.reviewed_by` (nullable)

### Translation memory
- `users.id` -> `user_translation_memory.user_id`
- `shared_translation_memory` has no FK (global cache keyed by hash/lang).

### Audit
- `users.id` -> `audit_events.user_id` (nullable)

## Common joins

### Project with its pages
```sql
SELECT p.*, pg.*
FROM projects p
LEFT JOIN pages pg ON pg.project_id = p.id
WHERE p.id = ?;
```

### Page with its source strings
```sql
SELECT ps.*, s.source_text, s.content_hash
FROM page_strings ps
JOIN source_strings s ON s.id = ps.string_id
WHERE ps.page_id = ?;
```

### Source string with all translations
```sql
SELECT s.*, t.target_language, t.translated_text, t.status
FROM source_strings s
LEFT JOIN translations t ON t.string_id = s.id
WHERE s.project_id = ?;
```

### Approved widget dictionary for a language
```sql
SELECT s.content_hash, t.translated_text
FROM source_strings s
JOIN translations t ON t.string_id = s.id
WHERE s.project_id = ? AND t.target_language = ? AND t.status = 'approved';
```

### Job progress (pending strings)
```sql
SELECT COUNT(DISTINCT s.id) AS n
FROM source_strings s
JOIN page_strings ps ON ps.string_id = s.id AND ps.page_id = ?   -- optional, only for page-scoped jobs
LEFT JOIN translations t ON t.string_id = s.id AND t.target_language = ?
WHERE s.project_id = ?
  AND (t.id IS NULL OR (t.status = 'failed' AND t.updated_at < job_created_at));
```

### Translation memory lookup
```sql
SELECT source_hash, translated_text
FROM shared_translation_memory
WHERE source_hash IN (...)
  AND source_lang = ? AND target_lang = ?;

-- per user:
SELECT source_hash, translated_text
FROM user_translation_memory
WHERE user_id = ? AND source_hash IN (...)
  AND source_lang = ? AND target_lang = ?;
```

### Dashboard counts
```sql
SELECT (SELECT COUNT(*) FROM projects) AS projects,
       (SELECT COUNT(*) FROM pages) AS pages,
       (SELECT COUNT(*) FROM source_strings) AS strings,
       (SELECT COUNT(*) FROM translations WHERE status = 'approved') AS approved,
       (SELECT COUNT(*) FROM translations WHERE status = 'draft') AS draft;
```

## Notes for Hostinger deployment

- Use `DATABASE_URL=mysql://user:pass@host:3306/dbname`.
- Run `npm run db:push` (or import `migrations/mysql_schema.sql`) to create tables.
- Ensure the MySQL user has privileges to create tables and foreign keys.
- `utf8mb4` charset is required for Arabic/Urdu content.
