#!/usr/bin/env node
import { spawnSync } from 'node:child_process';

const range = process.argv[2];
if (!range) {
    console.error('用法: node tools/changelog-from-commits.mjs <git-range>');
    process.exit(1);
}

const result = spawnSync('git', ['log', '--no-merges', '--reverse', '--format=%s%n%b%x1e', range], {
    encoding: 'utf8',
    maxBuffer: 16 * 1024 * 1024,
});
if (result.status !== 0) {
    console.error((result.stderr || 'git log 执行失败').trim());
    process.exit(result.status || 1);
}

const isReleaseCommit = subject =>
    /(?:^|\s)chore\(release\):/i.test(subject) ||
    /bump version|更新版本号/i.test(subject);

const lines = [];
for (const record of result.stdout.split('\x1e')) {
    const text = record.replace(/^\s+|\s+$/g, '');
    if (!text) {
        continue;
    }
    const [subjectLine, ...bodyLines] = text.split(/\r?\n/);
    const subject = subjectLine.trim();
    if (!subject || isReleaseCommit(subject)) {
        continue;
    }
    lines.push(`- ${subject}`);
    for (const rawLine of bodyLines) {
        const line = rawLine.trim();
        if (!line || /^(?:Signed-off-by|Co-authored-by|Reviewed-by):/i.test(line)) {
            continue;
        }
        const bullet = line.replace(/^[-*]\s+/, '');
        lines.push(`  - ${bullet}`);
    }
}

if (lines.length) {
    process.stdout.write(`${lines.join('\n')}\n`);
}
