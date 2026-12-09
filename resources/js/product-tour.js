import { driver } from 'driver.js';

/*
 * Onboarding product tour.
 *
 * The tour definition (sections, copy, anchors) is rendered by the
 * onboarding.product-tour Volt component from App\Support\ProductTour.
 * driver.js only draws the spotlight and popover for one step at a time;
 * this module owns the sequencing, because every link uses wire:navigate
 * and the tour has to survive the page body being swapped.
 */

const STORAGE_KEY = 'slm-product-tour';
const DESKTOP_QUERY = '(min-width: 768px)';
const NAVIGATION_GRACE_MS = 6000;
const SPLASH_POLL_MS = 100;
const SETTLE_REFRESH_MS = 400;

let config = null;
let steps = [];
let state = loadState();
let tour = null;
let direction = 1;
let leaving = false;
let leavingTimer = null;
let renderFrame = null;
let drawerObserver = null;
let pageToken = 0;
let arrowKeys = {};

function loadState() {
    try {
        const stored = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? 'null');

        if (stored && typeof stored === 'object') {
            return stored;
        }
    } catch (error) {
        // Storage can be unavailable (private mode, blocked cookies); fall back to memory.
    }

    return { status: 'idle' };
}

function setState(next) {
    state = next;

    try {
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    } catch (error) {
        // Progress then only lasts until the next full page load.
    }
}

function readConfig() {
    const root = document.querySelector('[data-product-tour]');

    if (!root?.dataset.config) {
        return null;
    }

    try {
        return JSON.parse(root.dataset.config);
    } catch (error) {
        return null;
    }
}

function serverWantsAutostart() {
    return document.querySelector('[data-product-tour]')?.dataset.autostart === 'true';
}

function buildSteps(definition) {
    return [
        { id: 'welcome', type: 'welcome' },
        ...definition.sections.flatMap((section, index) => [
            { id: `nav:${section.route}`, type: 'nav', section, index },
            ...section.steps.map((page) => ({
                id: `page:${section.route}:${page.anchor}`,
                type: 'page',
                section,
                index,
                page,
            })),
        ]),
        { id: 'more', type: 'more' },
        { id: 'finish', type: 'finish' },
    ];
}

function escapeHtml(value) {
    return String(value ?? '').replace(
        /[&<>"']/g,
        (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[character],
    );
}

function fill(template, values) {
    return Object.entries(values).reduce(
        (text, [key, value]) => text.replace(`:${key}`, value),
        template,
    );
}

function normalizePath(path) {
    return path.length > 1 ? path.replace(/\/+$/, '') : path;
}

function isOnPage(section) {
    return normalizePath(window.location.pathname) === normalizePath(section.path);
}

function prefersReducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function splashIsVisible() {
    return document.documentElement.classList.contains('app-splash-visible')
        && document.querySelector('.app-splash') !== null;
}

/**
 * getClientRects() rather than offsetParent, which is null for position: fixed
 * elements such as the mobile bottom tabs and the floating schedule button.
 */
function isVisible(element) {
    return element.getClientRects().length > 0
        && window.getComputedStyle(element).visibility !== 'hidden';
}

function firstVisible(selector) {
    return [...document.querySelectorAll(selector)].find(isVisible) ?? null;
}

function drawerIsOpen() {
    return document.querySelector('[data-mobile-nav]')?.dataset.open === 'true';
}

/**
 * Finds the control that leads to a section at the current viewport width:
 * a top navbar link or bottom tab when one is showing, otherwise the link
 * inside the mobile drawer, otherwise the button that opens that drawer.
 */
function resolveNavTarget(section) {
    const key = CSS.escape(section.route);

    if (drawerIsOpen()) {
        const drawerLink = firstVisible(`[data-tour-drawer="${key}"]`);

        if (drawerLink) {
            return { element: drawerLink, kind: 'link', label: section.label };
        }
    }

    const direct = firstVisible(`[data-tour-nav="${key}"]`);

    if (direct) {
        return { element: direct, kind: 'link', label: direct.dataset.tourNavLabel || section.label };
    }

    const menuToggle = firstVisible('[data-mobile-nav-toggle]');

    if (menuToggle && document.querySelector(`[data-tour-drawer="${key}"]`)) {
        return { element: menuToggle, kind: 'menu', label: section.label };
    }

    return null;
}

/**
 * Elements pinned to the lower part of the screen get their popover above them.
 */
function sideFor(element) {
    const rect = element.getBoundingClientRect();
    const fullyInView = rect.top >= 0 && rect.bottom <= window.innerHeight;

    return fullyInView && (rect.top + rect.bottom) / 2 > window.innerHeight * 0.55 ? 'top' : 'bottom';
}

function getTour() {
    tour ??= driver({
        animate: !prefersReducedMotion(),
        allowClose: true,
        overlayClickBehavior: 'none',
        overlayColor: '#3D2B1F',
        overlayOpacity: 0.55,
        stagePadding: 6,
        stageRadius: 12,
        popoverClass: 'slm-tour',
        // Fires for the close button and Escape only; destroy() below bypasses it.
        onDestroyStarted: () => finish(),
    });

    return tour;
}

function teardown() {
    arrowKeys = {};

    if (tour?.isActive()) {
        tour.destroy();
    }
}

function show({ element, title, body, instruction, progress, interactive = false, next, back }) {
    const buttons = ['close'];

    if (back) {
        buttons.unshift('previous');
    }

    if (next) {
        buttons.push('next');
    }

    arrowKeys = {
        ArrowRight: next?.viaArrowKey ? next.run : undefined,
        ArrowLeft: back?.viaArrowKey ? back.run : undefined,
    };

    getTour().highlight({
        element: element ?? undefined,
        disableActiveInteraction: !interactive,
        popover: {
            title: escapeHtml(title),
            description: escapeHtml(body),
            instruction: instruction ? escapeHtml(instruction) : undefined,
            side: element ? sideFor(element) : undefined,
            align: 'center',
            showButtons: buttons,
            showProgress: Boolean(progress),
            progressText: progress ? escapeHtml(progress) : '',
            nextBtnText: escapeHtml(next?.label ?? ''),
            prevBtnText: escapeHtml(back?.label ?? ''),
            onNextClick: () => next?.run(),
            onPrevClick: () => back?.run(),
        },
    });
}

function stepIndex() {
    const index = steps.findIndex((step) => step.id === state.step);

    return index === -1 ? 0 : index;
}

function currentStep() {
    return state.status === 'active' && steps.length > 0 ? steps[stepIndex()] : null;
}

function goTo(step, changes = {}) {
    setState({ ...state, ...changes, step: step.id });
    render();
}

function move(delta) {
    const target = stepIndex() + delta;

    direction = delta;

    if (target >= steps.length) {
        finish();

        return;
    }

    goTo(steps[Math.max(0, target)]);
}

function forward(label = config.labels.next) {
    return { label, run: () => move(1), viaArrowKey: true };
}

function backward(label = config.labels.back) {
    return { label, run: () => move(-1), viaArrowKey: true };
}

function progressFor(step) {
    return fill(config.labels.progress, {
        current: step.index + 1,
        total: config.sections.length,
    });
}

function visit(path) {
    if (normalizePath(window.location.pathname) === normalizePath(path)) {
        return;
    }

    if (typeof window.Livewire?.navigate === 'function') {
        window.Livewire.navigate(path);
    } else {
        window.location.assign(path);
    }
}

function renderWelcome() {
    show({
        title: config.welcome.title,
        body: config.welcome.body,
        next: { label: config.welcome.start, run: () => move(1) },
        back: { label: config.welcome.skip, run: () => finish() },
    });
}

function renderNav(step) {
    const { section } = step;
    const target = resolveNavTarget(section);

    if (isOnPage(section)) {
        // Arrived by tapping the highlighted button: carry on with the page itself.
        if (state.arriving === step.id) {
            direction = 1;
            goTo(steps[stepIndex() + 1], { arriving: null });

            return;
        }

        if (!target) {
            move(direction);

            return;
        }

        show({
            element: target.element,
            title: section.title,
            body: section.body,
            progress: progressFor(step),
            next: forward(),
            back: backward(),
        });

        return;
    }

    if (state.arriving !== step.id) {
        setState({ ...state, arriving: step.id });
    }

    if (!target) {
        show({
            title: section.title,
            body: section.body,
            progress: progressFor(step),
            next: { label: fill(config.labels.go, { label: section.label }), run: () => visit(section.path) },
            back: backward(),
        });

        return;
    }

    show({
        element: target.element,
        title: section.title,
        body: section.body,
        instruction: target.kind === 'menu'
            ? fill(config.labels.menu, { label: section.label })
            : fill(config.labels.tap, { target: target.label }),
        progress: progressFor(step),
        interactive: true,
        back: backward(),
    });
}

function renderPage(step) {
    if (!isOnPage(step.section)) {
        // The user ended up somewhere else: point them back at the section.
        goTo(steps.find((candidate) => candidate.id === `nav:${step.section.route}`));

        return;
    }

    const element = firstVisible(`[data-tour="${CSS.escape(step.page.anchor)}"]`);

    if (!element) {
        move(direction);

        return;
    }

    show({
        element,
        title: step.page.title,
        body: step.page.body,
        progress: progressFor(step),
        next: forward(),
        back: backward(),
    });
}

function renderMore() {
    const publicLinks = firstVisible('[data-tour-more]');
    const menuToggle = publicLinks ? null : firstVisible('[data-mobile-nav-toggle]');

    show({
        element: publicLinks ?? menuToggle,
        title: config.more.title,
        body: publicLinks ? config.more.body : config.more.mobile_body,
        next: forward(),
        back: backward(),
    });
}

function renderFinish() {
    show({
        title: config.finish.title,
        body: config.finish.body,
        next: {
            label: config.finish.action.label,
            run: () => {
                finish();
                visit(config.finish.action.path);
            },
        },
        back: { label: config.finish.done, run: () => finish() },
    });
}

function render() {
    if (renderFrame !== null) {
        window.cancelAnimationFrame(renderFrame);
        renderFrame = null;
    }

    const step = currentStep();

    if (!config || !step || leaving) {
        return;
    }

    switch (step.type) {
        case 'welcome':
            renderWelcome();
            break;
        case 'nav':
            renderNav(step);
            break;
        case 'page':
            renderPage(step);
            break;
        case 'more':
            renderMore();
            break;
        default:
            renderFinish();
    }
}

function scheduleRender() {
    if (renderFrame === null) {
        renderFrame = window.requestAnimationFrame(() => {
            renderFrame = null;
            render();
        });
    }
}

function start() {
    if (!config) {
        return;
    }

    direction = 1;
    setState({ user: config.user, status: 'active', step: 'welcome', arriving: null });
    render();
}

function reportSeen() {
    window.Livewire?.dispatch('product-tour-finished');
}

/**
 * Ends the tour for good, whether it was completed or skipped.
 */
function finish() {
    setState({ user: config?.user, status: 'done' });
    teardown();
    reportSeen();
}

function requestStart(fallbackUrl) {
    if (config) {
        start();

        return;
    }

    // Pages outside the app layout carry no tour definition: start on one that does.
    setState({ status: 'requested' });

    if (fallbackUrl) {
        window.location.assign(fallbackUrl);
    }
}

function whenSplashIsGone(callback) {
    const token = pageToken;

    const check = () => {
        if (token !== pageToken) {
            return;
        }

        if (splashIsVisible()) {
            window.setTimeout(check, SPLASH_POLL_MS);

            return;
        }

        callback();
    };

    check();
}

function observeDrawer() {
    drawerObserver?.disconnect();

    const root = document.querySelector('[data-mobile-nav]');

    if (!root) {
        return;
    }

    drawerObserver = new MutationObserver(() => {
        if (currentStep()?.type === 'nav') {
            scheduleRender();
        }
    });

    drawerObserver.observe(root, { attributes: true, attributeFilter: ['data-open'] });
}

function stopLeaving() {
    leaving = false;
    window.clearTimeout(leavingTimer);
    leavingTimer = null;
}

function onPageReady() {
    pageToken += 1;
    stopLeaving();
    teardown();

    config = readConfig();
    steps = config ? buildSteps(config) : [];
    observeDrawer();

    if (!config) {
        return;
    }

    // Progress belongs to one account; never resume it for another one on the same tab.
    if (state.user && state.user !== config.user) {
        setState({ status: 'idle' });
    }

    if (state.status === 'requested') {
        whenSplashIsGone(start);

        return;
    }

    if (state.status === 'active') {
        const token = pageToken;

        whenSplashIsGone(render);

        // Late layout shifts (fonts, images) can move the target after the first paint.
        window.setTimeout(() => {
            if (token === pageToken && tour?.isActive()) {
                tour.refresh();
            }
        }, SETTLE_REFRESH_MS);

        return;
    }

    if (state.status === 'done') {
        // The server never heard that the tour ended (request lost): tell it again.
        if (serverWantsAutostart()) {
            reportSeen();
        }

        return;
    }

    if (serverWantsAutostart()) {
        whenSplashIsGone(start);
    }
}

/**
 * Tapping the highlighted link starts a wire:navigate request. Clear the
 * spotlight right away so nothing stale is shown while the page loads.
 */
function onLinkClick(event) {
    const step = currentStep();

    if (step?.type !== 'nav' || isOnPage(step.section) || !(event.target instanceof Element)) {
        return;
    }

    const link = event.target.closest('a[href]');

    if (!link || normalizePath(new URL(link.href, window.location.href).pathname) !== normalizePath(step.section.path)) {
        return;
    }

    leaving = true;
    teardown();

    window.clearTimeout(leavingTimer);
    leavingTimer = window.setTimeout(() => {
        // The navigation never happened (new tab, network failure): show the step again.
        stopLeaving();
        render();
    }, NAVIGATION_GRACE_MS);
}

function onStartClick(event) {
    const trigger = event.target instanceof Element ? event.target.closest('[data-product-tour-start]') : null;

    if (trigger) {
        event.preventDefault();
        requestStart(trigger.dataset.productTourStart);
    }
}

function onKeydown(event) {
    const run = tour?.isActive() ? arrowKeys[event.key] : undefined;

    if (run && !event.defaultPrevented && !event.altKey && !event.ctrlKey && !event.metaKey) {
        event.preventDefault();
        run();
    }
}

if (!window.__slmProductTourBound) {
    window.__slmProductTourBound = true;

    document.addEventListener('livewire:navigating', () => {
        // Runs before Livewire caches the page for the back button, so no spotlight is cached.
        stopLeaving();
        teardown();
    });
    document.addEventListener('livewire:navigated', onPageReady);
    document.addEventListener('click', onLinkClick, true);
    document.addEventListener('click', onStartClick);
    document.addEventListener('keydown', onKeydown);

    window.matchMedia(DESKTOP_QUERY).addEventListener('change', () => {
        // The nav moves between the top bar and the bottom tabs at this breakpoint.
        if (currentStep()) {
            scheduleRender();
        }
    });
}
