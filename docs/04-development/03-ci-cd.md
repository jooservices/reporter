# CI and CD

Everything CI runs is the repository's own tooling. A green run therefore means exactly what a green
`make verify` and a green `tools/matrix` mean on a developer's machine — there is no second, weaker
definition of correct that only exists on a runner.

## On every push and every pull request

`.github/workflows/ci.yml`

| Job | What it does | Fails when |
|---|---|---|
| Package and static analysis | `composer validate --strict`, `composer lint`, `tools/check-traceability`, `php tools/check-docs.php` | metadata, PHPStan at level max, PSR-12, cyclomatic complexity above 10 or dead code, a renamed test in the requirement map, or a documentation example that no longer parses or runs |
| Runtime php85 | `tools/matrix php85` | any suite, any approved artifact, line coverage below 100 percent per file, mutation below 100 percent, or an advisory |
| Runtime php86 | `tools/matrix php86` | the same, minus the coverage gates: pcov does not build on 8.6 |
| Security (secrets) | `tools/scan secrets` | gitleaks finds anything in the tree or its history |
| Security (sast) | `tools/scan sast` | Semgrep's PHP ruleset finds anything |
| Security (osv) | `tools/scan osv` | OSV knows a vulnerability in `composer.lock` |
| Dependency advisories | `composer audit`, and dependency review on pull requests | an advisory, or a pull request that introduces one |
| Clean consumer install | `tools/clean-consumer-smoke` | the package does not install from a scratch project, or pulls in a framework |
| Coverage upload | Codecov and SonarQube, from the matrix measurements | an upload fails when its token is available |

The runtime jobs bring up the reference PostgreSQL and the Chromium renderer by service name and run
the whole chain inside the container, so the document suites really run there. They do not run on the
runner's PHP, which is why a defect that only appears without a local `vendor/` tree is caught here.

## Around it

| Workflow | When | What it protects |
|---|---|---|
| `codeql.yml` | push, pull request, weekly | CodeQL over the GitHub Actions this repository runs |
| `workflow-audit.yml` | changes to the automation, weekly | actionlint, shellcheck, hadolint, and zizmor for workflow permission and injection mistakes |
| `commitlint.yml` | pull request | every commit is `type(scope): Subject (JRPT-123)` |
| `semantic-pr.yml` | pull request | the title follows the same rule |
| `scorecard.yml` | push to develop, weekly | the OpenSSF supply-chain checks |
| `link-check.yml` | documentation changes, weekly | every link in the documentation resolves |
| `claude-review.yml` | every pull request | Claude Code reviews the change against the promises this package makes |
| `pr-labeler.yml`, `stale.yml` | pull request, daily | the review list stays readable |
| `release.yml` | a pushed `v*.*.*` tag | see below |

## Coverage upload, and why it is not a gate

The coverage job takes the measurements the php85 matrix produced, prints them, and uploads them to
**Codecov** (`CODECOV_TOKEN`) and **SonarQube** — SonarCloud by default, or `SONAR_HOST_URL` —
(`SONAR_TOKEN`), using `sonar-project.properties` and the clover report the matrix wrote.

Those two are **reporting**, not gates. The gates are 100 percent line coverage per file and a 100
percent mutation score, and they run inside the runtime matrix, where they fail the build.

Each service needs the project to exist on its side before it accepts an upload: Codecov answers
`Repository not found` for a repository that has not been added, and SonarCloud needs the project
key in `sonar-project.properties` to exist. So the uploads are behind one switch:

```text
Repository → Settings → Secrets and variables → Actions → Variables
COVERAGE_UPLOADS = enabled
```

Until it is set the two steps are skipped and the job prints exactly that, with what to do. A
skipped upload is visible in the log rather than silently absent, and no gate is weakened by it.

SonarCloud is also the only thing here that measures **duplication**. It measures it; it does not
gate on it. No required check fails a build for duplication today, so the engineering standard's
duplication limit is reported and reviewed, not enforced — and this page says so rather than letting
a reader assume a gate that does not exist.

## How a change reaches develop

Claude Code needs the GitHub App installed **and** a credential secret — `CLAUDE_CODE_OAUTH_TOKEN`
or `ANTHROPIC_API_KEY`. Installing the App does not create the secret on its own;
`claude /install-github-app` does both. Without a credential the job says so and stays green, rather
than letting a pull request look reviewed when nothing read it.

Claude Code reviews; it is not summoned by a comment. A comment trigger lets anyone who can write a
comment start a privileged job on a public repository, which is what zizmor's `dangerous-triggers`
audit is about, so this workflow runs on the pull request itself and nothing else.

`develop` is protected: no force push, no deletion, linear history, and every one of the CI checks
must pass. A change arrives through a pull request, which is reviewed before it merges — by the
maintainer, and by Claude Code, which reads the diff against the promises this package makes and
reports what it can point at.

## Releasing

A release happens when a `v*.*.*` tag is pushed, and only after the same gates:

1. the tagged commit must be on `main` or `develop`,
2. `tools/matrix php85` and `tools/matrix php86` must pass on the tag,
3. `tools/clean-consumer-smoke` must install and run the package from a scratch project,
4. `CHANGELOG.md` must have a section for the version being tagged,
5. only then is the GitHub release published.

See [the release checklist](04-release-checklist.md) for everything that must be shown before the
tag is pushed.

## Pinning

Every action is pinned to the commit of a release, with the version in a comment. Every container
image the tests and scanners use is pinned by digest or by an exact tag. Dependabot proposes the
updates weekly, in three groups — Composer, Actions, Docker — and each proposal runs the full chain
before it can be merged.
