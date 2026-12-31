import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

/**
 * The automated accessibility pass the rules ask for, run in both themes.
 *
 * Only WCAG 2.0/2.1 levels A and AA are gated: that is the project's standard (RGAA/EAA).
 * axe's `best-practice` tag is deliberately left out — it reports structural advice such as
 * "the page should have a level-one heading", which is worth acting on but is not a
 * conformance failure and would turn this suite into a style opinion.
 *
 * The Symfony debug toolbar is excluded: it is not part of the site, and it carries contrast
 * failures of its own. It is absent from the suite's own server (APP_DEBUG=0) but appears as
 * soon as someone points BASE_URL at the Docker dev stack.
 */

const WCAG_AA = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];

/** Three pages of six, as served by tests/e2e/cookbook-api-stub.php. */
const EVERY_RECIPE = 18;

const PAGES = [
    ['the homepage', '/'],
    ['Taquin', '/app/taquin'],
    ['Motus', '/app/motus'],
    ['the recipe list', '/app/cookbook'],
    ['the contact form', '/contact'],
    ['the legal notice', '/mentions-legales'],
    ['the terms of use', '/conditions-utilisation'],
    ['the site map', '/plan-du-site'],
    ['the sign-in form', '/login'],
];

/** An error page can be perfectly accessible: without this check, a 500 passes the audit. */
async function open(page, path) {
    const response = await page.goto(path);

    expect(response.status(), `${path} must render`).toBe(200);
}

/** Violations as readable lines, so a failure names the rule and the offending nodes. */
async function violationsOf(page) {
    // A colour caught halfway through a transition fails the contrast rule: Taquin fades its tiles
    // in when it shuffles. Endless animations never finish, so they are not waited for.
    await page.evaluate(() =>
        Promise.allSettled(
            document
                .getAnimations()
                .filter((animation) => Number.isFinite(animation.effect.getComputedTiming().endTime))
                .map((animation) => animation.finished),
        ),
    );

    const { violations } = await new AxeBuilder({ page })
        .withTags(WCAG_AA)
        .exclude('.sf-toolbar')
        .analyze();

    return violations.map(
        (v) =>
            `${v.id} [${v.impact}] ${v.help} — ${v.nodes.length} node(s): ` +
            v.nodes
                .slice(0, 5)
                .map((n) => n.target.join(' '))
                .join(' | '),
    );
}

/** Scrolls until the recipe count stops growing, and returns it. */
async function loadEveryRecipe(page) {
    const cards = page.locator('[data-slot="recipe-card"]');
    let previous = -1;

    for (let i = 0; i < 8; i++) {
        const count = await cards.count();
        if (count === previous) break;
        previous = count;
        await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
        await page.waitForTimeout(600);
    }

    return cards.count();
}

for (const colorScheme of ['light', 'dark']) {
    test.describe(`${colorScheme} theme`, () => {
        test.use({ colorScheme });

        for (const [name, path] of PAGES) {
            test(`${name} has no WCAG 2.1 AA violation`, async ({ page }) => {
                await open(page, path);

                expect(await violationsOf(page)).toEqual([]);
            });
        }

        test('the not-found page has no WCAG 2.1 AA violation and keeps the footer', async ({ page }) => {
            const response = await page.goto('/page-inexistante');

            expect(response.status()).toBe(404);
            await expect(page.getByRole('heading', { level: 1 })).toHaveText('Page introuvable');
            await expect(page.getByRole('contentinfo')).toBeVisible();
            expect(await violationsOf(page)).toEqual([]);
        });

        test('the homepage is audited with every section filled', async ({ page }) => {
            await open(page, '/');

            for (const section of ['#about p', '#experience h3', '#projects h3', '#projects img']) {
                await expect(page.locator(section).first()).toBeVisible();
            }
        });

        test('the contact form stays conformant once rejected', async ({ page }) => {
            await open(page, '/contact');
            await page.fill('#contact_name', 'Ada Test');
            await page.fill('#contact_email', 'ada@example.org');
            await page.fill('#contact_message', 'court');
            await page.click('#contact_submit');

            await expect(page.locator('#contact_message_error1')).toBeVisible();
            expect(await violationsOf(page)).toEqual([]);
        });

        test('the contact form buttons stay readable at 320 px', async ({ page }) => {
            await page.setViewportSize({ width: 320, height: 800 });
            await open(page, '/contact');

            const cancel = page.getByRole('link', { name: 'Annuler' });
            expect(await cancel.evaluate((link) => link.scrollWidth <= link.clientWidth)).toBe(true);

            const message = await page.locator('#contact_message').boundingBox();
            const submit = await page.locator('#contact_submit').boundingBox();
            expect(submit.y - (message.y + message.height)).toBeGreaterThanOrEqual(16);
        });

        /**
         * The cards appended by the infinite scroll are the same markup as the first screen
         * (see specs/005-cookbook-card-component), but only an audit run after loading proves
         * that what JavaScript inserts is still conformant.
         *
         * Reaching the last page also pins the paging chain itself: an observer reports
         * transitions, not states, and a short document used to stop producing them halfway.
         */
        test('the recipe list stays conformant once scrolled', async ({ page }) => {
            await open(page, '/app/cookbook');

            expect(await loadEveryRecipe(page)).toBe(EVERY_RECIPE);
            expect(await violationsOf(page)).toEqual([]);
        });
    });
}

test.describe('reduced motion', () => {
    test.use({ contextOptions: { reducedMotion: 'reduce' } });

    test('nothing on the homepage moves', async ({ page }) => {
        await open(page, '/');

        const moving = await page.evaluate(() => {
            const longest = (durations) => Math.max(...durations.split(',').map(parseFloat));

            return [...document.querySelectorAll('*')]
                .filter((element) => {
                    const style = getComputedStyle(element);

                    return (
                        style.scrollBehavior === 'smooth' ||
                        longest(style.transitionDuration) > 0.001 ||
                        longest(style.animationDuration) > 0.001
                    );
                })
                .map((element) => element.outerHTML.slice(0, 80));
        });

        expect(moving).toEqual([]);
    });

    // dialog_controller.js waits for `transitionend`: removing transitions altogether would
    // leave the trigger announcing the wrong state.
    test('a dialog still announces that it opens and closes', async ({ page }) => {
        await open(page, '/app/taquin');
        const trigger = page.locator('[data-dialog-target="trigger"]').first();

        await trigger.click();
        await expect(trigger).toHaveAttribute('aria-expanded', 'true');

        await page.keyboard.press('Escape');
        await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    });
});

test('the app names fit in their tiles at 320 px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await open(page, '/');

    const tile = page.getByRole('link', { name: 'Taquin' });
    // Longest name in production; the seeded row only carries a short one.
    const overflows = await tile.evaluate((link) => {
        const label = link.querySelector('span:last-child');
        label.textContent = 'Cookbook';

        return label.getBoundingClientRect().width > link.clientWidth;
    });

    expect(overflows).toBe(false);

    for (const name of ['Planning Educ’ (nouvelle fenêtre)', 'Pharenos En construction (nouvelle fenêtre)']) {
        const external = page.getByRole('link', { name });
        expect(
            await external.evaluate(
                (link) => link.scrollWidth > link.clientWidth || link.scrollHeight > link.clientHeight,
            ),
            name,
        ).toBe(false);
    }
});

for (const [name, path] of PAGES) {
    for (const width of [320, 768]) {
        test(`${name}: the footer is reachable and uncovered at ${width} px`, async ({ page }) => {
            await page.setViewportSize({ width, height: 640 });
            await open(page, path);

            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);

            // The wheel, not scrollIntoView: a script still scrolls a page whose overflow is hidden.
            await page.mouse.move(160, 300);
            // Scrolled and measured together: the recipe list grows as it is scrolled, and pushes
            // the footer away again until its last page is loaded.
            await expect(async () => {
                await page.mouse.wheel(0, 5000);
                await expect(page.getByRole('contentinfo')).toBeInViewport({ ratio: 0.95, timeout: 500 });

                const covered = await page.getByRole('contentinfo').evaluate((footer) =>
                    [...footer.querySelectorAll('a')]
                        .filter((link) => {
                            const { left, right, top, bottom } = link.getBoundingClientRect();
                            const corners = [[left, top], [right, top], [left, bottom], [right, bottom]];
                            // 4 px in: the very corner of a rounded button is not part of it.
                            const inset = (value, from, to) => Math.min(Math.max(value, from + 4), to - 4);

                            return corners.some(
                                ([x, y]) => !link.contains(document.elementFromPoint(inset(x, left, right), inset(y, top, bottom))),
                            );
                        })
                        .map((link) => link.textContent.trim()),
                );
                expect(covered).toEqual([]);
            }).toPass({ timeout: 15_000 });
        });
    }
}

test('Motus still fills a phone screen, with the footer below it', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 667 });
    await open(page, '/app/motus');

    const keyboard = await page.locator('[data-motus-target="keyboard"]').boundingBox();
    expect(keyboard.y + keyboard.height).toBeLessThanOrEqual(667);
    await expect(page.getByRole('contentinfo')).not.toBeInViewport();
});
