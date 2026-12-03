import { ref } from 'vue';

// Sons da mesa gerados no próprio navegador (Web Audio), sem ficheiros para descarregar.
// O botão de silêncio fica guardado no navegador de cada jogador.

const STORAGE_KEY = 'truco:som-desligado';

function readMuted() {
    try {
        return window.localStorage.getItem(STORAGE_KEY) === '1';
    } catch {
        return false;
    }
}

const muted = ref(readMuted());
let ctx = null;

// Os navegadores só deixam tocar som depois de um toque ou clique na página.
function unlock() {
    if (!ctx) {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        if (!AudioContext) return;
        ctx = new AudioContext();
    }
    if (ctx.state === 'suspended') ctx.resume();
}

if (typeof window !== 'undefined') {
    window.addEventListener('pointerdown', unlock, { passive: true });
    window.addEventListener('keydown', unlock);
}

function ready() {
    return !muted.value && ctx && ctx.state === 'running';
}

/** Uma nota simples com ataque rápido e fim suave. */
function tone(freq, { start = 0, duration = 0.15, type = 'sine', volume = 0.2, slideTo = null } = {}) {
    const t = ctx.currentTime + start;
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.type = type;
    osc.frequency.setValueAtTime(freq, t);
    if (slideTo) osc.frequency.exponentialRampToValueAtTime(slideTo, t + duration);
    gain.gain.setValueAtTime(0.0001, t);
    gain.gain.exponentialRampToValueAtTime(volume, t + 0.01);
    gain.gain.exponentialRampToValueAtTime(0.0001, t + duration);
    osc.connect(gain).connect(ctx.destination);
    osc.start(t);
    osc.stop(t + duration + 0.05);
}

/** Ruído curto e filtrado: o "zás" de uma carta a deslizar na mesa. */
function swish({ start = 0, duration = 0.12, volume = 0.25, freq = 2500 } = {}) {
    const t = ctx.currentTime + start;
    const length = Math.floor(ctx.sampleRate * duration);
    const buffer = ctx.createBuffer(1, length, ctx.sampleRate);
    const data = buffer.getChannelData(0);
    for (let i = 0; i < length; i++) data[i] = (Math.random() * 2 - 1) * (1 - i / length);
    const source = ctx.createBufferSource();
    source.buffer = buffer;
    const filter = ctx.createBiquadFilter();
    filter.type = 'bandpass';
    filter.frequency.value = freq;
    const gain = ctx.createGain();
    gain.gain.value = volume;
    source.connect(filter).connect(gain).connect(ctx.destination);
    source.start(t);
}

const effects = {
    card: () => swish(),
    deal: () => [0, 0.08, 0.16, 0.24, 0.32, 0.4].forEach((start) => swish({ start, volume: 0.15, freq: 3000 })),
    turn: () => {
        tone(660, { duration: 0.12, volume: 0.15 });
        tone(880, { start: 0.12, duration: 0.2, volume: 0.15 });
    },
    // Quanto mais alto o pedido, mais grave e forte o grito.
    truco: (level = 1) => {
        const base = 220 + level * 40;
        [0, 0.09, 0.18].forEach((start, i) => tone(base * [1, 1.26, 1.5][i], { start, duration: 0.35, type: 'sawtooth', volume: 0.12 }));
        tone(base * 2, { start: 0.3, duration: 0.45, type: 'square', volume: 0.08 });
    },
    accept: () => [523, 659, 784].forEach((f, i) => tone(f, { start: i * 0.08, duration: 0.18, type: 'triangle', volume: 0.18 })),
    run: () => tone(440, { duration: 0.4, type: 'triangle', volume: 0.18, slideTo: 180 }),
    roundWon: () => tone(784, { duration: 0.18, type: 'triangle', volume: 0.15 }),
    roundLost: () => tone(330, { duration: 0.2, type: 'triangle', volume: 0.12 }),
    handWon: () => [523, 659, 784, 1047].forEach((f, i) => tone(f, { start: i * 0.1, duration: 0.25, type: 'triangle', volume: 0.18 })),
    handLost: () => [392, 330, 262].forEach((f, i) => tone(f, { start: i * 0.12, duration: 0.25, type: 'triangle', volume: 0.15 })),
    chat: () => tone(1200, { duration: 0.08, volume: 0.08, slideTo: 1500 }),
};

export function useSounds() {
    function play(name, ...args) {
        if (!ready() || !effects[name]) return;
        try {
            effects[name](...args);
        } catch {
            // Som é um extra: nunca deve partir a mesa.
        }
    }

    function toggleMute() {
        muted.value = !muted.value;
        try {
            window.localStorage.setItem(STORAGE_KEY, muted.value ? '1' : '0');
        } catch {
            // Sem armazenamento (ex.: janela privada): vale só para esta visita.
        }
        if (!muted.value) {
            unlock();
            play('turn');
        }
    }

    return { muted, play, toggleMute };
}
