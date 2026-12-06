#!/usr/bin/env node
// git pre-push hook:
//  - refuses pushes to master (everything goes through a PR)
//  - refuses a push that changes app code (backend/, frontend/) without adding a changes/<name>.md fragment
// git passes "<local ref> <local sha> <remote ref> <remote sha>" lines on stdin.
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';

const ZERO = /^0+$/;
const APP_CODE = /^(?:backend|frontend)\//;
const NOT_APP_CODE = /(?:^|\/)(?:CLAUDE|README)\.md$/;
const FRAGMENT = /^changes\/(?!README\.md$)[^/]+\.md$/;

/** @param {string[]} args @param {string} cwd */
function git(args, cwd) {
  return execFileSync('git', args, { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
}

/**
 * The commit to compare against: where this push diverges from master.
 * @param {string} sha @param {string} cwd
 */
function baseFor(sha, cwd) {
  for (const ref of ['origin/master', 'master']) {
    try {
      return git(['merge-base', sha, ref], cwd);
    } catch {
      // try the next ref
    }
  }
  return null;
}

/**
 * @param {string} stdin
 * @param {string} cwd
 * @returns {string[]} reasons to refuse; empty means the push may go ahead
 */
export function checkPush(stdin, cwd) {
  const problems = [];
  for (const line of stdin.split('\n')) {
    const [localRef, localSha, remoteRef] = line.trim().split(/\s+/);
    if (localRef === undefined || localSha === undefined || remoteRef === undefined) continue;
    if (/^refs\/heads\/(?:master|main)$/.test(remoteRef)) {
      problems.push(`Pushen naar ${remoteRef} is niet toegestaan. Push een eigen branch en open een PR.`);
      continue;
    }
    if (ZERO.test(localSha)) continue; // branch deletion

    const base = baseFor(localSha, cwd);
    if (base === null) continue; // unrelated history: nothing sensible to compare
    const changed = git(['diff', '--name-only', `${base}..${localSha}`], cwd).split('\n').filter(Boolean);
    const added = git(['diff', '--name-only', '--diff-filter=A', `${base}..${localSha}`], cwd).split('\n');
    const touchesApp = changed.some((f) => APP_CODE.test(f) && !NOT_APP_CODE.test(f));
    if (touchesApp && !added.some((f) => FRAGMENT.test(f))) {
      problems.push(
        `${remoteRef}: app-code gewijzigd zonder changelog-fragment. Voeg changes/<naam>.md toe met een bump-veld (major/minor/patch).`,
      );
    }
  }
  return problems;
}

if (import.meta.url === pathToFileURL(process.argv[1] ?? '').href) {
  const problems = checkPush(readFileSync(0, 'utf8'), process.cwd());
  if (problems.length > 0) {
    process.stderr.write(`pre-push geweigerd:\n- ${problems.join('\n- ')}\n`);
    process.exit(1);
  }
}
