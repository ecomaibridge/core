# Contributing to EcomAIBridge

Thank you for your interest in contributing to EcomAIBridge! This guide will help you get started.

## Before You Start

### Open an Issue First

**All contributions must start with a GitHub Issue.** Do not submit a Pull Request without an approved issue.

- Bug fixes: open a bug report, wait for confirmation it's a valid bug
- New features: open a feature request, wait for approval before writing code
- New connectors: open an issue describing which platform and version you plan to support

This prevents wasted effort. If your idea doesn't align with the project direction, it's better to find out before you write code.

## How to Contribute

### Reporting Bugs

- Open a [GitHub Issue](../../issues) with a clear title and description
- Include steps to reproduce the bug
- Mention your PHP version, platform (WooCommerce/OpenCart/PrestaShop), and OS
- Include relevant lines from `logs/error.log` if applicable

### Suggesting Features

- Open a [GitHub Issue](../../issues) with the "feature request" label
- Describe the use case and why it would be useful
- Wait for a maintainer response before starting work

### Contributing Code

1. **Open an issue first** and get approval (see above)
2. **Fork** the repository
3. **Create a branch** from `main`: `git checkout -b feature/your-feature`
4. **One PR = one thing** — do not bundle multiple features or fixes in a single PR
5. **Keep it small** — PRs that touch more than 5-10 files need a very good reason
6. **Include tests** — if your change can't be tested with the existing test suite, explain why
7. **Test** your changes against a real ecommerce database
8. **Submit a Pull Request** that references the approved issue

### Pull Request Rules

- **Reference the issue** — every PR must link to an approved issue (e.g., "Fixes #12")
- **One change per PR** — a bug fix is one PR, a new feature is another PR. Never combine them
- **No unrelated changes** — don't refactor, reformat, or "improve" code outside the scope of your PR
- **No new dependencies** — EcomAIBridge has zero external dependencies. PRs that add Composer packages, npm modules, or external libraries will be closed
- **Write a clear description** — explain what you changed and why. The reviewer should understand your PR without reading every line of code

### What Will Get Your PR Closed

- PRs without an approved issue
- PRs that bundle multiple unrelated changes
- PRs that add external dependencies
- PRs that modify core architecture without prior discussion
- PRs with no description or unclear intent
- PRs that don't follow the coding standards below

### Adding a New Connector (Most Welcome!)

This is the most impactful way to contribute. Connectors are self-contained and follow a clear pattern:

1. Open an issue first — mention the platform and version(s) you'll support
2. Create a new file: `src/connectors/YourPlatformConnector.php`
3. Implement the `ConnectorInterface` (see `src/connectors/ConnectorInterface.php`)
4. Study `WooConnector.php` or `OpenCartConnector.php` as reference implementations
5. Register your connector in `src/helpers/ConnectorFactory.php`
6. Add the platform config section in `config/config.example.php`
7. Test with a real database from your platform
8. Submit a PR with details about which platform version(s) you tested against

## Coding Standards

- **PHP 7.4+** compatibility required (no PHP 8-only features)
- **Zero dependencies** — no Composer packages. Pure PHP with built-in extensions only
- **PSR-12** style: 4-space indentation, opening braces on the same line
- **Type hints** where practical
- **No globals** — use Config class for configuration access

## Architecture Principles

- **Config-driven** — behavior changes via `config.php`, not code changes
- **Platform-agnostic** — connectors abstract platform differences, transformers normalize output
- **Read-only by default** — no writes to the ecommerce database
- **Fail safely** — never break the store, log errors gracefully

## Contributor License Agreement

By submitting a Pull Request, you agree that:

- Your contribution is licensed under the [GNU Affero General Public License v3.0 (AGPL-3.0)](LICENSE)
- You grant the project maintainer (Prasad R Bapat / EcomAIBridge) a perpetual, worldwide, non-exclusive, royalty-free, irrevocable license to use, reproduce, modify, sublicense, and distribute your contribution under any license, including proprietary and commercial licenses
- This dual-licensing right allows the maintainer to offer the same codebase under commercial terms to customers who need proprietary use without AGPL obligations
- You have the right to submit this contribution (it is your original work or you have permission to submit it)
- You understand that your contribution is provided as-is and the maintainer is under no obligation to accept it

## Review Process

This is maintained by a solo developer. Please be patient:

- PRs are reviewed when time allows — this may take days or weeks
- You may be asked to make changes before a PR is merged
- Not every PR will be accepted, even if the code is good. It must fit the project direction
- A "no" is not personal — it means the change doesn't align with the roadmap

## Questions?

Open an issue. Please do not submit a PR to "start a conversation" — issues are for that.
