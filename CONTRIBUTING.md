# Contributing

Contributions are **welcome** and will be fully **credited**.

Please read and understand the contribution guide before creating an issue or pull request.

## Etiquette

This project is open source, and as such, the maintainers give their free time to build and maintain the source code
held within. They make the code freely available in the hope that it will be of use to other developers. It would be
extremely unfair for them to suffer abuse or anger for their hard work.

Please be considerate towards maintainers when raising issues or presenting pull requests. Let's show the
world that developers are civilized and selfless people.

It's the duty of the maintainer to ensure that all submissions to the project are of sufficient
quality to benefit the project. Many developers have different skills, strengths, and weaknesses. Respect the maintainer's decision, and do not be upset or abusive if your submission is not used.

## Procedure

Before filing an issue:

- Attempt to replicate the problem, to ensure that it wasn't a coincidental incident.
- Check to make sure your feature suggestion isn't already present within the project.
- Check the pull requests tab to ensure that the bug doesn't have a fix in progress.
- Check the pull requests tab to ensure that the feature isn't already in progress.

Before submitting a pull request:

- Check the codebase to ensure that your feature doesn't already exist.
- Check the pull requests to ensure that another person hasn't already submitted the feature or fix.
- Link resolved issues in the PR body using [GitHub keywords](https://docs.github.com/en/issues/tracking-your-work-with-issues/linking-a-pull-request-to-an-issue) (`Closes #123`, `Fixes #123`, or `Resolves #123`) so they auto-close on merge.

## Requirements

- **Add tests!** - Your patch won't be accepted if it doesn't have tests. Run `composer test` (and keep coverage green).
- **Lint & analyse** - Run `composer lint` (Pint) and `composer analyse` (Larastan / PHPStan) before opening a PR.
- **Document any change in behaviour** - Keep `README.md` and other docs up to date.
- **Consider our release cycle** - We try to follow [SemVer v2.0.0](https://semver.org/). Randomly breaking public APIs is not an option.
- **One pull request per feature** - If you want to do more than one thing, send multiple pull requests.
- **Send coherent history** - Make sure each individual commit in your pull request is meaningful.

## Host / workbench verification

This package is a library: Testbench + `workbench/app/Providers/WorkbenchPanelProvider.php` cover panel registration in CI. Before a release, also smoke-test in a real Filament v5 host:

1. `composer require coolsam/filament-chatter` (or path repository to this clone).
2. `php artisan filament-chatter:install` (or wire the plugin manually).
3. Open an Edit / View page with `HasChatter` / `ChatterEditRecord` and confirm composer, thread, activities, files, and reactions.
4. Post as an internal user (note + external), attach a file, schedule an activity, check My activities / Audit log.
5. Optional: enable broadcasting and confirm the panel refreshes after another session posts; embed `<x-chatter::portal />` on a front-office page.

Local package-only smoke (no full demo app):

```bash
composer test
# optional: vendor/bin/testbench serve  # start yourself; do not leave it running in automation
```

**Happy coding**!
