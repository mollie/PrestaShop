import { test, expect } from '@playwright/test';
import { execFileSync, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { NO_RECORDING } from '../helpers/mollie-key';

// The fake key below is shaped like a real one, so a trace of this spec would
// get the whole report blocked by the scan it tests.
test.use(NO_RECORDING);

const SCRIPT = path.resolve(__dirname, '../scripts/scan-report-for-keys.sh');
const FAKE_KEY = 'test_' + 'Fake0Key1For2Scan3Tests4Only5x';
const PLACEHOLDER = 'test_' + 'x'.repeat(30);

function reportWith(files: Record<string, string>, nestedZip = false): string {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'scan-report-'));
  const inner = path.join(dir, 'inner');
  fs.mkdirSync(inner);
  for (const [name, content] of Object.entries(files)) {
    fs.writeFileSync(path.join(inner, name), content);
  }
  const report = path.join(dir, 'blob-report');
  fs.mkdirSync(report);
  if (nestedZip) {
    execFileSync('zip', ['-q', '-r', 'trace.zip', '.'], { cwd: inner });
    const resources = path.join(dir, 'outer');
    fs.mkdirSync(resources);
    fs.renameSync(path.join(inner, 'trace.zip'), path.join(resources, 'trace.zip'));
    execFileSync('zip', ['-q', '-r', path.join(report, 'run.zip'), '.'], { cwd: resources });
    return report;
  }
  execFileSync('zip', ['-q', '-r', path.join(report, 'run.zip'), '.'], { cwd: inner });
  return report;
}

function scan(report: string, env: Record<string, string> = {}) {
  return spawnSync('bash', [SCRIPT, report], { env: { ...process.env, ...env }, encoding: 'utf8' });
}

test.describe('report scan', () => {
  test('blocks and deletes a report with a key in a step title', () => {
    const report = reportWith({ 'report.jsonl': `{"title":"Fill \\"${FAKE_KEY}\\" getByTestId('x')"}\n` });
    const result = scan(report);

    expect(result.status).toBe(1);
    expect(result.stdout).toContain('Report blocked');
    expect(result.stdout).not.toContain(FAKE_KEY);
    expect(fs.existsSync(report)).toBe(false);
  });

  test('finds a key inside a zip inside the report zip', () => {
    const report = reportWith({ 'trace.network': `{"postData":"apiKey=${FAKE_KEY}"}` }, true);

    expect(scan(report).status).toBe(1);
    expect(fs.existsSync(report)).toBe(false);
  });

  test('finds a configured secret that is not shaped like a key', () => {
    const report = reportWith({ 'report.jsonl': 'token=s3cr3t-tunnel-value-123\n' });
    const result = scan(report, { SECRET_VALUES: 'unrelated-value-000\ns3cr3t-tunnel-value-123' });

    expect(result.status).toBe(1);
    expect(result.stdout).not.toContain('s3cr3t-tunnel-value-123');
  });

  test('passes a clean report and keeps it', () => {
    const report = reportWith({ 'report.jsonl': `{"title":"Fill \\"${PLACEHOLDER}\\"","id":"tr_abc123"}\n` });
    const result = scan(report, { SECRET_VALUES: 'not-in-the-report-000' });

    expect(result.status).toBe(0);
    expect(fs.existsSync(path.join(report, 'run.zip'))).toBe(true);
  });

  test('passes when there is no report at all', () => {
    expect(scan(path.join(os.tmpdir(), 'no-such-report-dir')).status).toBe(0);
  });
});
