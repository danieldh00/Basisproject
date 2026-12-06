import assert from 'node:assert/strict';
import { test } from 'node:test';
import { checkPush } from '../../../.githooks/pre-push.mjs';
import { git, makeRepo, writeFiles } from './helpers.mjs';

const ZERO = '0'.repeat(40);

/** @param {string} dir */
function commit(dir, files) {
  writeFiles(dir, files);
  git(['add', '-A'], dir);
  git(['commit', '-qm', 'change'], dir);
  return git(['rev-parse', 'HEAD'], dir);
}

test('refuses pushes to master', () => {
  const dir = makeRepo();
  const sha = git(['rev-parse', 'HEAD'], dir);
  assert.equal(checkPush(`refs/heads/master ${sha} refs/heads/master ${ZERO}\n`, dir).length, 1);
});

test('refuses app changes without a changes/ fragment', () => {
  const dir = makeRepo();
  const sha = commit(dir, { 'backend/app/X.php': '<?php\n' });
  assert.equal(checkPush(`refs/heads/feature ${sha} refs/heads/feature ${ZERO}\n`, dir).length, 1);
});

test('accepts app changes with a fragment, and non-app changes without one', () => {
  const dir = makeRepo();
  const sha = commit(dir, { 'frontend/src/x.ts': 'export {}\n', 'changes/x.md': '---\nbump: patch\n---\nx\n' });
  assert.deepEqual(checkPush(`refs/heads/feature ${sha} refs/heads/feature ${ZERO}\n`, dir), []);

  const docsOnly = makeRepo();
  const docSha = commit(docsOnly, { 'docs/WERKWIJZE.md': 'x\n', 'backend/CLAUDE.md': 'x\n' });
  assert.deepEqual(checkPush(`refs/heads/feature ${docSha} refs/heads/feature ${ZERO}\n`, docsOnly), []);
});

test('ignores branch deletions', () => {
  const dir = makeRepo();
  assert.deepEqual(checkPush(`(delete) ${ZERO} refs/heads/feature ${ZERO}\n`, dir), []);
});
