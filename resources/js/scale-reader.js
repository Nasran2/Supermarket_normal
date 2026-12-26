// Only documented, explicit net-weight messages are accepted. Never extract a
// number from arbitrary bytes: it could be a PLU, gross weight, price or error.
export function parseScaleLine(line, format = 'STATUS') {
  const text = String(line).trim();
  const match =
    format === 'STATUS'
      ? text.match(/^(ST|US),\s*NT,\s*([+-]?\d+(?:\.\d{1,3})?)\s*(kg|g)$/i)
      : text.match(/^([+-]?\d+(?:\.\d{1,3})?)\s*(kg|g)$/i);
  if (!match) return null;
  const value = match[format === 'STATUS' ? 2 : 1];
  const unit = match[format === 'STATUS' ? 3 : 2].toLowerCase();
  return { value, unit, stable: format === 'STATUS' ? match[1].toUpperCase() === 'ST' : null };
}

export function createLineFramer(onLine, maxLength = 256) {
  let buffer = '',
    dropping = false;
  return (chunk) => {
    for (const character of chunk) {
      if (character === '\r' || character === '\n') {
        if (!dropping && buffer) onLine(buffer);
        buffer = '';
        dropping = false;
      } else if (!dropping) {
        buffer += character;
        if (buffer.length > maxLength) {
          buffer = '';
          dropping = true;
          onLine('');
        }
      }
    }
  };
}

export function createSerialScale({
  settings,
  onReading,
  onStatus,
  onRaw = () => {},
  serial = globalThis.navigator?.serial,
}) {
  let port = null,
    reader = null,
    task = null,
    stopped = true,
    connecting = false,
    generation = 0,
    selectedPort = null;
  async function disconnect({ forget = false } = {}) {
    if (forget) selectedPort = null;
    generation++;
    stopped = true;
    if (reader) await reader.cancel().catch(() => {});
    if (task) await task;
    if (port) await port.close().catch(() => {});
    port = null;
    reader = null;
    task = null;
    onReading(null);
    onStatus('Not connected', false);
  }
  async function connect({ resume = false } = {}) {
    if (resume && !selectedPort) return;
    if (connecting || port) return;
    if (!serial)
      throw new Error(
        'Use desktop Chrome or Edge with HTTPS or localhost to connect a serial scale.',
      );
    connecting = true;
    const current = ++generation;
    let candidate = null;
    try {
      candidate = selectedPort ?? (await serial.requestPort());
      if (current !== generation) return;
      await candidate.open({
        baudRate: Number(settings.scale_baud),
        dataBits: Number(settings.scale_data_bits),
        parity: settings.scale_parity,
        stopBits: Number(settings.scale_stop_bits),
        flowControl: 'none',
      });
      if (current !== generation) {
        await candidate.close().catch(() => {});
        return;
      }
      port = candidate;
      selectedPort = candidate;
      stopped = false;
      reader = port.readable.getReader();
      onReading(null);
      onStatus('Connected - waiting for net weight', true);
      const decoder = new TextDecoder();
      const frame = createLineFramer((line) => {
        onRaw(line);
        onReading(parseScaleLine(line, settings.scale_serial_format));
      });
      task = (async () => {
        try {
          while (!stopped) {
            const { value, done } = await reader.read();
            if (done) break;
            frame(decoder.decode(value, { stream: true }));
          }
        } catch {
          if (!stopped) onStatus('Connection lost. Reconnect the scale.', false);
        } finally {
          reader?.releaseLock();
          reader = null;
          onReading(null);
          if (!stopped) {
            const lostPort = port;
            port = null;
            await lostPort?.close().catch(() => {});
            onStatus('Connection lost. Reconnect the scale.', false);
          }
        }
      })();
    } catch (error) {
      if (port === candidate) port = null;
      selectedPort = null;
      await candidate?.close().catch(() => {});
      throw error;
    } finally {
      connecting = false;
    }
  }
  return { connect, disconnect, resume: () => connect({ resume: true }) };
}
