let cachedVoices = [];
let lastSpeakAt = 0;

function normalizeLang(lang) {
    return String(lang || '')
        .trim()
        .replace('_', '-');
}

function languagePrefix(lang) {
    return normalizeLang(lang).toLowerCase().split('-')[0];
}

function isAppleTouchDevice() {
    if (typeof navigator === 'undefined') {
        return false;
    }

    const ua = navigator.userAgent || '';

    if (/iPhone|iPad|iPod/i.test(ua)) {
        return true;
    }

    // iPadOS reports as MacIntel with touch.
    return navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1;
}

function refreshVoices() {
    if (! window.speechSynthesis || typeof window.speechSynthesis.getVoices !== 'function') {
        cachedVoices = [];

        return cachedVoices;
    }

    const voices = window.speechSynthesis.getVoices();
    if (voices.length) {
        cachedVoices = voices;
    }

    return cachedVoices;
}

function waitForVoices() {
    const existing = refreshVoices();
    if (existing.length) {
        return Promise.resolve(existing);
    }

    return new Promise((resolve) => {
        let settled = false;

        const finish = () => {
            if (settled) {
                return;
            }

            settled = true;
            window.speechSynthesis?.removeEventListener?.('voiceschanged', onChange);
            resolve(refreshVoices());
        };

        const onChange = () => {
            if (refreshVoices().length) {
                finish();
            }
        };

        window.speechSynthesis?.addEventListener?.('voiceschanged', onChange);
        refreshVoices();
        setTimeout(finish, 400);
    });
}

function scoreVoice(voice, requestedLang) {
    const requested = normalizeLang(requestedLang).toLowerCase();
    const prefix = languagePrefix(requested);
    const voiceLang = normalizeLang(voice.lang).toLowerCase();
    const name = String(voice.name || '').toLowerCase();

    let score = 0;

    if (voiceLang === requested) {
        score += 100;
    } else if (voiceLang.startsWith(`${prefix}-`) || voiceLang === prefix) {
        score += 70;
    } else if (voiceLang.startsWith(prefix)) {
        score += 40;
    } else {
        return -1;
    }

    // Prefer named German/local voices when several match.
    if (prefix === 'de' && (name.includes('german') || name.includes('deutsch'))) {
        score += 15;
    }

    if (voice.localService) {
        score += 5;
    }

    if (name.includes('enhanced') || name.includes('premium') || name.includes('siri')) {
        score += 8;
    }

    return score;
}

function pickVoice(voices, lang) {
    let best = null;
    let bestScore = -1;

    for (const voice of voices) {
        const score = scoreVoice(voice, lang);
        if (score > bestScore) {
            best = voice;
            bestScore = score;
        }
    }

    return best;
}

function speakNow(text, lang, voices) {
    const utterance = new SpeechSynthesisUtterance(text);
    const locale = normalizeLang(lang) || 'en-US';
    utterance.lang = locale;
    utterance.rate = 0.95;
    utterance.volume = 1;

    const voice = pickVoice(voices, locale);
    if (voice) {
        // iOS often ignores lang for non-English unless voice is set explicitly.
        utterance.voice = voice;
        utterance.lang = normalizeLang(voice.lang) || locale;
    }

    const synth = window.speechSynthesis;
    const appleTouch = isAppleTouchDevice();
    const wasBusy = synth.speaking || synth.pending;

    if (wasBusy) {
        synth.cancel();
    }

    const speak = () => {
        synth.speak(utterance);

        // WebKit can leave the synth paused after speak().
        if (synth.paused) {
            synth.resume();
        }
    };

    // Mobile browsers require speak() inside the tap/pointer call stack.
    // Desktop Chrome can drop an utterance right after cancel(), so defer only then.
    if (appleTouch || ! wasBusy) {
        speak();

        return;
    }

    setTimeout(speak, 0);
}

export function speakWord({ text, lang } = {}) {
    const utteranceText = String(text || '').trim();
    if (! utteranceText) {
        return;
    }

    if (typeof window === 'undefined' || ! window.speechSynthesis || typeof SpeechSynthesisUtterance === 'undefined') {
        return;
    }

    // getVoices() often fills during the tap gesture on iOS — call here, not earlier.
    const voices = refreshVoices();
    speakNow(utteranceText, lang, voices);

    if (! voices.length) {
        waitForVoices();
    }
}

function speakButtonFromEvent(event) {
    const target = event.target;

    if (! (target instanceof Element)) {
        return null;
    }

    return target.closest('[data-speak]');
}

function onSpeakPointerDown(event) {
    // Touch / pen must speak here — iOS drops user-activation by the time click fires.
    if (event.pointerType === 'mouse') {
        return;
    }

    if (typeof event.button === 'number' && event.button !== 0) {
        return;
    }

    const button = speakButtonFromEvent(event);
    if (! button) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();

    const now = Date.now();
    if (now - lastSpeakAt < 280) {
        return;
    }
    lastSpeakAt = now;

    speakWord({
        text: button.getAttribute('data-speak-text') || '',
        lang: button.getAttribute('data-speak-lang') || '',
    });
}

function onSpeakClick(event) {
    const button = speakButtonFromEvent(event);
    if (! button) {
        return;
    }

    // Touch already handled on pointerdown; ignore the synthetic click.
    if (lastSpeakAt && Date.now() - lastSpeakAt < 280) {
        event.preventDefault();
        event.stopPropagation();

        return;
    }

    event.preventDefault();
    event.stopPropagation();

    lastSpeakAt = Date.now();

    speakWord({
        text: button.getAttribute('data-speak-text') || '',
        lang: button.getAttribute('data-speak-lang') || '',
    });
}

function bindSpeakControls() {
    if (typeof document === 'undefined') {
        return;
    }

    document.addEventListener('pointerdown', onSpeakPointerDown, true);
    document.addEventListener('click', onSpeakClick, true);
}

window.SpeakLoudSpeak = speakWord;

if (typeof window !== 'undefined') {
    if (window.speechSynthesis) {
        refreshVoices();
        window.speechSynthesis.addEventListener?.('voiceschanged', refreshVoices);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindSpeakControls, { once: true });
    } else {
        bindSpeakControls();
    }
}
