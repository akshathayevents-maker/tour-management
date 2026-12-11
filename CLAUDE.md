<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>

## Dashboard / list-widget data-volume rule

Any widget that lists records (dashboard panels, summary feeds, "recent X" lists) must be designed to look correct at both ends of the data range — a brand-new company with zero records, and an established one with hundreds — not just whatever the dev/demo data happens to show.

- **Cap the query, never the display math.** Use `->limit(n)` on the rows you render, but compute any *count* shown to the user (badges, KPI numbers, ratio bars) from a separate, unlimited `->count()` query. Never call `->count()` on an already-`limit()`-ed collection — it silently reports the cap instead of the truth (e.g. "5 overdue" when there are actually 140).
- **Say when a list is truncated.** If a panel shows a capped subset, show the real total somewhere near it ("Showing 8 of 142") or link to a full index page — never let a capped list look complete when it isn't.
- **Bound the panel's height, not just its row count.** Give capped lists a `max-height` + `overflow-y-auto` so a company with the maximum number of rows doesn't blow out the layout or push siblings around; a company with 1 row should still look intentional, not like a mostly-empty box.
- **Every list needs a real empty state** (zero rows) — compact, not a large decorative panel — and it must be visually distinct from the truncated-list state.
