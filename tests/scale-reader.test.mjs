import test from 'node:test';
import assert from 'node:assert/strict';
import {
  parseScaleLine,
  createLineFramer,
  createSerialScale,
} from '../resources/js/scale-reader.js';
test('net weight parses kg/g, stable/unstable and signed zero', () => {
  assert.deepEqual(parseScaleLine('ST,NT,+000.750kg'), {
    value: '+000.750',
    unit: 'kg',
    stable: true,
  });
  assert.equal(parseScaleLine('US,NT,750g').stable, false);
  assert.equal(parseScaleLine('ST,NT,-0.010kg').value, '-0.010');
  assert.equal(parseScaleLine('750 g', 'PLAIN').stable, null);
});
test('price, gross, overload, unknown units, multiple fields and unframed numbers are rejected', () => {
  for (const text of [
    'ST,GS,0.750kg',
    'OL',
    'ST,NT,12lb',
    'PRICE 750',
    '750',
    'ST,NT,750kg,200',
    'ST,NT,1.1234kg',
    '\u0002ST,NT,1kg',
  ])
    assert.equal(parseScaleLine(text), null, text);
});
test('split packets and CR/LF boundaries are handled; overflowing packets cannot become readings', () => {
  const lines = [];
  const frame = createLineFramer((line) => lines.push(line), 20);
  frame('ST,NT,0.');
  frame('750kg\r\nUS,NT,2g\n');
  assert.deepEqual(lines, ['ST,NT,0.750kg', 'US,NT,2g']);
  frame('X'.repeat(30) + 'ST,NT,1kg\nST,NT,2kg\r');
  assert.deepEqual(lines.slice(2), ['', 'ST,NT,2kg']);
});
test('serial reader disconnect releases the reader and port', async () => {
  let controller,
    closed = false,
    readings = [];
  const port = {
    readable: new ReadableStream({
      start(c) {
        controller = c;
      },
    }),
    async open() {},
    async close() {
      closed = true;
    },
  };
  const options = {
    settings: {
      scale_serial_verified: true,
      scale_baud: 9600,
      scale_data_bits: 8,
      scale_parity: 'none',
      scale_stop_bits: 1,
      scale_serial_format: 'STATUS',
    },
    serial: {
      async requestPort() {
        return port;
      },
    },
    onReading: (r) => readings.push(r),
    onStatus: () => {},
  };
  const reader = createSerialScale(options);
  await reader.connect();
  controller.enqueue(new TextEncoder().encode('ST,NT,0.750kg\r'));
  await new Promise((resolve) => setTimeout(resolve, 0));
  assert.equal(readings.at(-1).value, '0.750');
  await reader.disconnect();
  assert.equal(closed, true);
  assert.equal(readings.at(-1), null);
  await assert.rejects(createSerialScale({ ...options, serial: null }).connect(), /Chrome/);
});
test('closing while the browser port chooser is open cannot leave a late connection running', async () => {
  let choose,
    opened = false;
  const reader = createSerialScale({
    settings: { scale_serial_verified: true },
    serial: { requestPort: () => new Promise((resolve) => (choose = resolve)) },
    onReading: () => {},
    onStatus: () => {},
  });
  const connecting = reader.connect();
  await reader.disconnect();
  choose({
    async open() {
      opened = true;
    },
    async close() {},
  });
  await connecting;
  assert.equal(opened, false);
});
test('reopening can resume the port the cashier already selected without another chooser', async () => {
  let requests = 0;
  const port = {
    get readable() {
      return new ReadableStream({ start() {} });
    },
    async open() {},
    async close() {},
  };
  const reader = createSerialScale({
    settings: { scale_baud: 9600, scale_data_bits: 8, scale_parity: 'none', scale_stop_bits: 1 },
    serial: {
      async requestPort() {
        requests++;
        return port;
      },
    },
    onReading: () => {},
    onStatus: () => {},
  });
  await reader.resume();
  assert.equal(requests, 0);
  await reader.connect();
  await reader.disconnect();
  await reader.resume();
  assert.equal(requests, 1);
  await reader.disconnect({ forget: true });
  await reader.resume();
  assert.equal(requests, 1);
});
