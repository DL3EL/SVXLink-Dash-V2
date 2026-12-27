<!-- Kompakte Inline-Leiste für das SvxLink Dashboard (dl3el/sound/widget_inline.php) -->
<div id="svx-inline-trx" style="display: inline-flex; flex-wrap: wrap; align-items: center; gap: 6px; padding: 4px 8px; background: #eef2f5; border: 1px solid #b0bec5; border-radius: 6px; vertical-align: middle; font-family: sans-serif; font-size: 13px;">

  <!-- HTTPS-Hinweis (erscheint nur, wenn Dashboard über HTTP aufgerufen wurde) -->
  <a id="svx-https-link" href="#" style="display: none; padding: 6px 10px; background: #0c5460; color: #fff; text-decoration: none; border-radius: 4px; font-weight: bold;" title="Für Mikrofon-Zugriff auf HTTPS wechseln">
    HTTPS aktivieren
  </a>

  <!-- Verbinden / Trennen -->
  <button type="button" id="svx-btn-connect" style="padding: 7px 10px; font-size: 13px; font-weight: bold; cursor: pointer; background: #2980b9; color: white; border: none; border-radius: 4px;">
    WebTRX Start
  </button>

  <!-- PTT Button -->
  <button type="button" id="svx-btn-ptt" disabled style="padding: 7px 18px; min-width: 125px; font-size: 14px; font-weight: bold; background: #95a5a6; color: white; border: none; border-radius: 4px; cursor: not-allowed; user-select: none;">
    PTT (Aus)
  </button>

  <!-- Kompakter RX-Pegel-Regler -->
  <div style="display: inline-flex; align-items: center; gap: 4px; color: #333;" title="RX-Audio Verstärkung im Browser">
    <span>RX:</span>
    <input type="range" id="svx-rx-vol" min="0.5" max="5.0" step="0.1" value="1.0" style="width: 65px; cursor: pointer;">
    <span id="svx-rx-val" style="min-width: 28px; font-weight: bold;">2.5x</span>
  </div>
</div>

<script>
(() => {
  let ws = null;
  let audioCtx = null;
  let nextPlayTime = 0;
  let isTransmitting = false;
  let pttReleaseTimer = null;
  const PTT_TAIL_MS = 400;

  const btnConnect = document.getElementById('svx-btn-connect');
  const btnPtt = document.getElementById('svx-btn-ptt');
  const httpsLink = document.getElementById('svx-https-link');
  const volSlider = document.getElementById('svx-rx-vol');
  const volVal = document.getElementById('svx-rx-val');

  // Gespeicherten RX-Pegel wiederherstellen
  const savedVol = sessionStorage.getItem('svx_rx_vol');
  if (savedVol) {
    volSlider.value = savedVol;
    volVal.innerText = savedVol + "x";
  }

  volSlider.oninput = () => {
    volVal.innerText = volSlider.value + "x";
    sessionStorage.setItem('svx_rx_vol', volSlider.value);
  };

  // Prüfen, ob HTTPS / Mikrofon verfügbar ist
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    httpsLink.style.display = 'inline-block';
    httpsLink.href = `https://${window.location.hostname}${window.location.pathname}${window.location.search}`;
    btnConnect.innerText = "WebTRX (Nur RX)";
  }

  async function connectRadio() {
    if (ws && ws.readyState === WebSocket.OPEN) {
      sessionStorage.removeItem('svx_auto_connect');
      ws.close();
      return;
    }

    const protocol = window.location.protocol === 'https:' ? 'wss:' : 'ws:';
    ws = new WebSocket(`${protocol}//${window.location.host}/ws/radio`);
    ws.binaryType = 'arraybuffer';

    audioCtx = new (window.AudioContext || window.webkitAudioContext)({ sampleRate: 48000 });
    if (audioCtx.state === 'suspended') {
      await audioCtx.resume();
    }
    nextPlayTime = 0;

    const rxGain = audioCtx.createGain();
    rxGain.gain.value = parseFloat(volSlider.value);
    rxGain.connect(audioCtx.destination);

    volSlider.oninput = () => {
      rxGain.gain.value = parseFloat(volSlider.value);
      volVal.innerText = volSlider.value + "x";
      sessionStorage.setItem('svx_rx_vol', volSlider.value);
    };

    ws.onopen = async () => {
      sessionStorage.setItem('svx_auto_connect', 'true');
      btnConnect.innerText = "Trennen";
      btnConnect.style.background = "#e67e22";

      try {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
          throw new Error("Kein HTTPS");
        }

        const stream = await navigator.mediaDevices.getUserMedia({ 
          audio: { echoCancellation: true, noiseSuppression: true } 
        });

        const micSource = audioCtx.createMediaStreamSource(stream);
        const micGain = audioCtx.createGain();
        micGain.gain.value = 3.5;

        const processor = audioCtx.createScriptProcessor(4096, 1, 1);
        const muteNode = audioCtx.createGain();
        muteNode.gain.value = 0;

        processor.onaudioprocess = (e) => {
          if (!isTransmitting || ws.readyState !== WebSocket.OPEN) return;
          const input = e.inputBuffer.getChannelData(0);
          const int16 = new Int16Array(input.length);
          for (let i = 0; i < input.length; i++) {
            int16[i] = Math.max(-1, Math.min(1, input[i])) * 32767;
          }
          ws.send(int16.buffer);
        };

        micSource.connect(micGain);
        micGain.connect(processor);
        processor.connect(muteNode);
        muteNode.connect(audioCtx.destination);

        btnPtt.disabled = false;
        btnPtt.style.background = "#2c3e50";
        btnPtt.style.cursor = "pointer";
        btnPtt.innerText = "PTT (Halten)";

      } catch (err) {
        btnPtt.disabled = true;
        btnPtt.innerText = "PTT (Nur RX)";
      }
    };

    ws.onmessage = (event) => {
      if (typeof event.data === "string") return;
      if (audioCtx && audioCtx.state === 'suspended') {
        audioCtx.resume();
      }
      const int16Data = new Int16Array(event.data);
      const float32Data = new Float32Array(int16Data.length);
      for (let i = 0; i < int16Data.length; i++) {
        float32Data[i] = int16Data[i] / 32768.0;
      }

      const buffer = audioCtx.createBuffer(1, float32Data.length, 48000);
      buffer.getChannelData(0).set(float32Data);

      const source = audioCtx.createBufferSource();
      source.buffer = buffer;
      source.connect(rxGain);

      if (nextPlayTime < audioCtx.currentTime) {
        nextPlayTime = audioCtx.currentTime;
      }
      source.start(nextPlayTime);
      nextPlayTime += buffer.duration;
    };

    ws.onclose = () => {
      isTransmitting = false;
      if (pttReleaseTimer) clearTimeout(pttReleaseTimer);
      btnConnect.innerText = (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) ? "WebTRX (Nur RX)" : "WebTRX Start";
      btnConnect.style.background = "#2980b9";
      btnPtt.disabled = true;
      btnPtt.style.background = "#95a5a6";
      btnPtt.style.cursor = "not-allowed";
      btnPtt.innerText = "PTT (Aus)";
      if (audioCtx) audioCtx.close();
    };
  }

  btnConnect.onclick = connectRadio;

  const startTx = () => {
    if (btnPtt.disabled || !ws || ws.readyState !== WebSocket.OPEN) return;
    if (pttReleaseTimer) {
      clearTimeout(pttReleaseTimer);
      pttReleaseTimer = null;
    }
    if (!isTransmitting) {
      isTransmitting = true;
      ws.send("PTT_ON");
    }
    btnPtt.style.background = "#c0392b";
    btnPtt.innerText = "SENDE (TX)";
  };

  const stopTx = () => {
    if (!isTransmitting) return;
    btnPtt.style.background = "#e67e22";
    btnPtt.innerText = "Nachlauf...";
    pttReleaseTimer = setTimeout(() => {
      isTransmitting = false;
      if (ws && ws.readyState === WebSocket.OPEN) {
        ws.send("PTT_OFF");
      }
      btnPtt.style.background = "#2c3e50";
      btnPtt.innerText = "PTT (Halten)";
      pttReleaseTimer = null;
    }, PTT_TAIL_MS);
  };

  btnPtt.onmousedown = startTx;
  btnPtt.onmouseup = stopTx;
  btnPtt.onmouseleave = stopTx;
  btnPtt.ontouchstart = (e) => { e.preventDefault(); startTx(); };
  btnPtt.ontouchend = stopTx;

  // Auto-Reconnect nach Talkgroup-Wechsel
  if (sessionStorage.getItem('svx_auto_connect') === 'true') {
    setTimeout(connectRadio, 300);
  }
})();
</script>
