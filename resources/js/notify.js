/**
 * Plays a short chime when something new needs this screen's attention: a vote, a rejoin request or a tie to
 * break for a player, a new agenda for a spectator. The dashboards render the reasons as keys, such as
 * "vote:12", and pass them to window.notifyAttention() on every change. The chime plays for a key that was not
 * there before, never for what was already waiting when the page opened.
 *
 * The sound is made with the Web Audio API, so there is no sound file to load. Browsers only allow sound after
 * the visitor touched the page, so the audio is unlocked on the first tap or key press.
 */

export const MUTE_KEY = 'ti-voting:sound-muted';

let audioContext = null;
let previousKeys = null; // null until the first render of the page

function context() {
    const AudioContext = window.AudioContext || window.webkitAudioContext;
    if (!AudioContext) {
        return null;
    }

    audioContext ??= new AudioContext();

    return audioContext;
}

function unlock() {
    const audio = context();
    if (audio && audio.state === 'suspended') {
        audio.resume();
    }
}

['pointerdown', 'keydown'].forEach((type) => document.addEventListener(type, unlock, { capture: true, passive: true }));

export function isMuted() {
    try {
        return localStorage.getItem(MUTE_KEY) === '1';
    } catch {
        return false;
    }
}

export function setMuted(muted) {
    try {
        localStorage.setItem(MUTE_KEY, muted ? '1' : '0');
    } catch {
        // Private browsing without storage, the choice lasts until the page is closed
    }
}

// Two rising notes, soft enough to hear across the table without startling anyone
export function chime() {
    const audio = context();
    if (!audio || audio.state !== 'running') {
        return;
    }

    const start = audio.currentTime;
    [[659.25, 0], [987.77, 0.14]].forEach(([frequency, delay]) => {
        const oscillator = audio.createOscillator();
        const gain = audio.createGain();
        oscillator.type = 'sine';
        oscillator.frequency.value = frequency;
        gain.gain.setValueAtTime(0, start + delay);
        gain.gain.linearRampToValueAtTime(0.25, start + delay + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.001, start + delay + 0.6);
        oscillator.connect(gain).connect(audio.destination);
        oscillator.start(start + delay);
        oscillator.stop(start + delay + 0.65);
    });
}

window.notifyAttention = (keys) => {
    const previous = previousKeys;
    previousKeys = keys;

    if (previous === null || isMuted() || !keys.some((key) => !previous.includes(key))) {
        return;
    }

    chime();
    navigator.vibrate?.(200);
};

// For a tap on the sound button: that tap allows the sound, which can take a moment to start
function preview() {
    context()?.resume().then(chime);
}

window.soundNotifications = { isMuted, setMuted, preview };
