// Tones are generated in the browser, so there are no audio files to install.
let ctx;

function tone(freq, start, length, type = 'sine', volume = 0.35) {
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    const at = ctx.currentTime + start;
    osc.type = type;
    osc.frequency.value = freq;
    gain.gain.setValueAtTime(volume, at);
    gain.gain.exponentialRampToValueAtTime(0.001, at + length);
    osc.connect(gain).connect(ctx.destination);
    osc.start(at);
    osc.stop(at + length);
}

export function play(kind) {
    try {
        ctx ??= new AudioContext();
        ctx.resume();
        if (kind === 'accept') tone(880, 0, 0.12);
        if (kind === 'pass') [660, 880, 1320].forEach((f, i) => tone(f, i * 0.13, 0.22));
        if (kind === 'error') { tone(300, 0, 0.18, 'square', 0.2); tone(300, 0.24, 0.18, 'square', 0.2); }
        if (kind === 'mismatch') [0, 0.45, 0.9, 1.35].forEach((t) => { tone(440, t, 0.2, 'sawtooth'); tone(220, t + 0.2, 0.22, 'sawtooth'); });
    } catch {
        // Sound is a helper only. The screen always says the same thing in words.
    }
}
