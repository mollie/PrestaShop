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

const tempDirs: string[] = [];

test.afterEach(() => {
  for (const dir of tempDirs.splice(0)) fs.rmSync(dir, { recursive: true, force: true });
});

function reportWith(files: Record<string, string>, nestedZip = false): string {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'scan-report-'));
  tempDirs.push(dir);
  const inner = path.join(dir, 'inner');
  fs.mkdirSync(inner);
  for (const [name, content] of Object.entries(files)) {
    fs.writeFileSync(path.join(inner, name), content);
  }
  const report = path.join(dir, 'blob-report');
  fs.mkdirSync(report);
  let source = inner;
  if (nestedZip) {
    execFileSync('zip', ['-q', '-r', 'trace.zip', '.'], { cwd: inner });
    source = path.join(dir, 'outer');
    fs.mkdirSync(source);
    fs.renameSync(path.join(inner, 'trace.zip'), path.join(source, 'trace.zip'));
  }
  execFileSync('zip', ['-q', '-r', path.join(report, 'run.zip'), '.'], { cwd: source });
  return report;
}

function scan(report: string | string[], env: Record<string, string> = {}) {
  return spawnSync('bash', [SCRIPT, ...[report].flat()], { env: { ...process.env, ...env }, encoding: 'utf8' });
}

test.describe('report scan', () => {
  test('blocks and deletes a report with a key in a step title', () => {
    const report = reportWith({ 'report.jsonl': `{"title":"Fill \\"${FAKE_KEY}\\" getByTestId('x')"}\n` });
    const result = scan(report);

    expect(result.status).toBe(1);
    expect(result.stdout).toContain('Report blocked');
    expect(result.stdout.includes(FAKE_KEY), 'the scan printed the whole key').toBe(false);
    expect(fs.existsSync(report)).toBe(false);
  });

  test('finds a key inside a zip inside the report zip', () => {
    const report = reportWith({ 'trace.network': `{"postData":"apiKey=${FAKE_KEY}"}` }, true);

    expect(scan(report).status).toBe(1);
    expect(fs.existsSync(report)).toBe(false);
  });

  test('finds a key right after an escaped newline or a percent code', () => {
    const report = reportWith({
      'report.jsonl': `{"message":"Error:\\n${FAKE_KEY}"}\n`,
      'trace.network': `{"postData":"key%3D${FAKE_KEY.replace('test_', 'live_')}"}`,
    });
    const result = scan(report);

    expect(result.status).toBe(1);
    expect(result.stdout.match(/Report blocked/g)?.length).toBe(2);
  });

  test('blocks a report with an archive it cannot unpack', () => {
    const report = reportWith({ 'report.jsonl': '{}\n' });
    fs.writeFileSync(path.join(report, 'broken.zip'), 'PK\u0003\u0004 not really a zip');
    const result = scan(report);

    expect(result.status).toBe(1);
    expect(result.stdout).toContain('could not be unpacked');
    expect(fs.existsSync(report)).toBe(false);
  });

  test('finds a configured secret that is not shaped like a key', () => {
    const report = reportWith({ 'report.jsonl': 'token=s3cr3t-tunnel-value-123\n' });
    const result = scan(report, { SECRET_VALUES: 'unrelated-value-000\ns3cr3t-tunnel-value-123' });

    expect(result.status).toBe(1);
    expect(result.stdout.includes('s3cr3t-tunnel-value-123'), 'the scan printed the secret').toBe(false);
  });

  test('passes a clean report and keeps it', () => {
    const report = reportWith({
      'report.jsonl': `{"title":"Fill \\"${PLACEHOLDER}\\"","id":"tr_abc123","other":"sk_${FAKE_KEY}"}\n`,
    });
    const result = scan(report, { SECRET_VALUES: 'not-in-the-report-000' });

    expect(result.status).toBe(0);
    expect(fs.existsSync(path.join(report, 'run.zip'))).toBe(true);
  });

  test('scans every target and deletes them all on a hit', () => {
    const clean = reportWith({ 'report.jsonl': '{}\n' });
    const withKey = reportWith({ 'tunnel.log': `token ${FAKE_KEY}\n` });
    const result = scan([clean, withKey]);

    expect(result.status).toBe(1);
    expect(fs.existsSync(clean)).toBe(false);
    expect(fs.existsSync(withKey)).toBe(false);
  });

  test('deletes the report when there are more hits than it prints', () => {
    const files = Object.fromEntries(Array.from({ length: 3000 }, (_, i) => [`step-${i}.txt`, `${FAKE_KEY}\n`]));
    const report = reportWith(files);
    const result = scan(report);

    expect(result.status).toBe(1);
    expect(result.stdout.match(/Report blocked/g)?.length).toBe(20);
    expect(fs.existsSync(report)).toBe(false);
  });

  test('deletes the report when the scan itself fails', () => {
    test.skip(process.getuid?.() === 0, 'root can read any file, so the copy cannot be made to fail');
    const report = reportWith({ 'report.jsonl': '{}\n' });
    const unreadable = path.join(report, 'unreadable.txt');
    fs.writeFileSync(unreadable, 'x');
    fs.chmodSync(unreadable, 0o000);
    const result = scan(report);

    expect(result.status).not.toBe(0);
    expect(fs.existsSync(report)).toBe(false);
  });

  test('passes when there is no report at all', () => {
    expect(scan(path.join(os.tmpdir(), 'no-such-report-dir')).status).toBe(0);
  });
});
