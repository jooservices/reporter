/**
 * The commit convention of this repository: type(scope): Subject (JRPT-123). It is the same rule
 * `.ai/project.json` enforces locally, so a commit that passes the hook passes CI.
 *
 * @type {import('@commitlint/types').UserConfig}
 */
export default {
    defaultIgnores: true,
    // CI sets this only from the trusted pull request author context.
    ignores: [
        (message) =>
            process.env.DEPENDABOT_PR === 'true' &&
            /^(?:chore\((?:deps|deps-dev)\)|ci\(deps\)): (?:[Bb]ump\s+|lockfile maintenance)/u.test(message),
    ],
    rules: {
        'header-max-length': [2, 'always', 120],
        'header-min-length': [2, 'always', 10],
        'header-full-stop': [2, 'never', '.'],
        'type-enum': [
            2,
            'always',
            ['feat', 'fix', 'docs', 'style', 'refactor', 'perf', 'test', 'build', 'ci', 'chore', 'revert'],
        ],
        'type-empty': [2, 'never'],
        'type-case': [2, 'always', 'lower-case'],
        'scope-empty': [2, 'never'],
        'subject-empty': [2, 'never'],
        'subject-case': [2, 'always', ['sentence-case']],
        'ticket-reference': [2, 'always'],
    },
    plugins: [
        {
            rules: {
                // The ticket the commit closes is part of the subject, so `git log` alone answers
                // which ticket changed a line.
                'ticket-reference': ({ subject }) => [
                    /\(JRPT-\d+(, JRPT-\d+)*\)$/u.test(subject ?? ''),
                    'subject must end with the ticket it closes, for example (JRPT-21)',
                ],
            },
        },
    ],
};
