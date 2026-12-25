// @ts-check
import { test, expect } from '@playwright/test';

const HOME = '/app/index.php?page=Home';
const GUIDE = '/app/index.php?page=Guide';
const DASHBOARD = '/app/index.php?page=Dashboard';
const SERVICE = '/app/index.php?analytics=';
const HOME_PATH = '/app/index.php?page=Home';

/**
 * Reads a report of the day as the report service gives it.
 * @param {import('@playwright/test').Page} page
 * @param {string} query the query after `analytics=report&`
 */
async function report(page, query) {
	const response = await page.request.get(SERVICE + 'report&range=today&' + query);
	expect(response.status()).toBe(200);
	return (await response.json()).data;
}

/**
 * Sends what the tracker holds and waits for the collector's answer.
 * @param {import('@playwright/test').Page} page
 */
async function flush(page) {
	const answered = page.waitForResponse((response) => response.url().includes('analytics=collect'));
	await page.evaluate(() => /** @type {any} */ (window).PradoAnalytics.flush());
	expect((await answered).status()).toBe(204);
}

/**
 * The manager's parts. Playwright's locators reach into its open shadow root.
 * @param {import('@playwright/test').Page} page
 */
function manager(page) {
	const host = page.locator('[data-prado-analytics-ui]');
	return {
		pill: host.locator('button.pill'),
		menu: host.getByRole('menu', { name: 'Analytics manager' }),
		tray: host.getByRole('region', { name: 'Page analytics' }),
		heat: host.locator('canvas.heat'),
		item: (/** @type {string} */ name) => host.getByRole('menu').locator('button', { hasText: name }),
		state: () => page.evaluate(() => /** @type {any} */ (window).PradoAnalyticsManager.getState()),
	};
}

test.describe('tracker', () => {
	test('a page view is recorded and the browser reports to it', async ({ page }) => {
		const before = (await report(page, 'r=page&path=' + encodeURIComponent(HOME_PATH))).totals.pageviews;
		await page.goto(HOME);
		expect(await page.evaluate(() => /** @type {any} */ (window).PradoAnalytics.isTracking())).toBe(true);
		expect(await page.evaluate(() => /** @type {any} */ (window).PradoAnalytics.getPath())).toBe(HOME_PATH);
		await flush(page);
		const after = (await report(page, 'r=page&path=' + encodeURIComponent(HOME_PATH))).totals.pageviews;
		expect(after).toBe(before + 1);
		const cookies = await page.context().cookies();
		const visitor = cookies.find((cookie) => cookie.name === '_pa');
		expect(visitor?.httpOnly).toBe(true);
		expect(visitor?.sameSite).toBe('Lax');
	});

	test('a second page of the visit joins the session and names the page before', async ({ page }) => {
		await page.goto(HOME);
		await page.locator('#hero-guide').click();
		await expect(page).toHaveURL(/page=Guide/);
		const next = await report(page, 'r=page&path=' + encodeURIComponent(HOME_PATH));
		expect(next.next.map((/** @type {any} */ row) => row.label)).toContain('/app/index.php?page=Guide');
	});

	test('a server-side event of a postback and a client event are recorded', async ({ page }) => {
		const count = async (/** @type {string} */ name) => {
			const rows = await report(page, 'r=breakdown&d=event');
			return rows.find((/** @type {any} */ row) => row.label === name)?.events ?? 0;
		};
		const signups = await count('newsletter_signup');
		const custom = await count('spec_event');
		await page.goto(HOME);
		await page.locator('input[type=text]').first().fill('tea@example.com');
		await page.getByRole('button', { name: 'Subscribe' }).click();
		await expect(page.locator('.note')).not.toBeEmpty();
		expect(await count('newsletter_signup')).toBe(signups + 1);
		await page.evaluate(() => /** @type {any} */ (window).PradoAnalytics.event('spec_event', { label: 'from the spec', value: 2 }));
		await flush(page);
		expect(await count('spec_event')).toBe(custom + 1);
	});

	test('scroll depth of a long page reaches the report', async ({ page }) => {
		await page.goto(GUIDE);
		await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
		await page.waitForTimeout(300);
		await flush(page);
		const data = await report(page, 'r=page&path=' + encodeURIComponent('/app/index.php?page=Guide'));
		expect(data.totals.avg_scroll).toBeGreaterThan(0);
		expect(data.scroll.views).toBeGreaterThan(0);
	});

	test('a click becomes a heat-map cell on the element it hit', async ({ page }) => {
		await page.goto(HOME);
		await page.locator('main h1').click();
		await flush(page);
		const data = await report(page, 'r=heat&kind=1&path=' + encodeURIComponent(HOME_PATH));
		expect(data.cells.some((/** @type {any} */ cell) => /h1/.test(cell.s))).toBe(true);
	});

	test('a visitor who opts out is no longer recorded', async ({ page }) => {
		await page.goto(HOME);
		const ui = manager(page);
		await ui.pill.click();
		const saved = page.waitForResponse((response) => response.url().includes('analytics=optout'));
		await ui.item('Do not record my visits').click();
		expect((await saved).status()).toBe(200);
		expect((await page.context().cookies()).some((cookie) => cookie.name === '_pa_optout')).toBe(true);
		const before = (await report(page, 'r=page&path=' + encodeURIComponent(HOME_PATH))).totals.pageviews;
		await page.goto(HOME);
		expect(await page.evaluate(() => typeof /** @type {any} */ (window).PradoAnalyticsConfig)).toBe('undefined');
		expect((await report(page, 'r=page&path=' + encodeURIComponent(HOME_PATH))).totals.pageviews).toBe(before);
	});

	test('a report under a key that is no hit\'s stores nothing', async ({ page }) => {
		const response = await page.request.post(SERVICE + 'collect', { data: { k: 'f'.repeat(32), e: [{ n: 'forged_event' }] } });
		// The collector does not say whether a key exists.
		expect(response.status()).toBe(204);
		const rows = await report(page, 'r=breakdown&d=event');
		expect(rows.some((/** @type {any} */ row) => row.label === 'forged_event')).toBe(false);
	});
});

test.describe('manager', () => {
	test('the pill opens a menu that turns the heat map on', async ({ page }) => {
		await page.goto(HOME);
		const ui = manager(page);
		await expect(ui.pill).toBeVisible();
		await expect(ui.pill).toContainText('views');
		await ui.pill.click();
		await expect(ui.menu).toBeVisible();
		await ui.item('Click heat map').click();
		expect((await ui.state()).layers.click).toBe(true);
		await expect(ui.heat).toBeVisible();
		await page.keyboard.press('Escape');
		await expect(ui.menu).toBeHidden();
		// The choice outlives the page.
		await page.reload();
		expect((await manager(page).state()).layers.click).toBe(true);
	});

	test('the tray slides in, shows the page and moves to a side', async ({ page }) => {
		await page.goto(HOME);
		const ui = manager(page);
		await ui.pill.click();
		await ui.item('Open the tray').click();
		await expect(ui.tray).toBeVisible();
		await expect(ui.tray).toContainText('This page');
		await expect(ui.tray).toContainText('Views');
		await ui.tray.locator('button[data-dock=right]').click();
		expect((await ui.state()).dock).toBe('right');
		const box = await ui.tray.boundingBox();
		const width = page.viewportSize()?.width ?? 0;
		expect(Math.round((box?.x ?? 0) + (box?.width ?? 0))).toBe(width);
		await ui.tray.getByRole('button', { name: 'Close the tray' }).click();
		expect((await ui.state()).tray).toBe(false);
	});

	test('the pill moves with the keyboard and stays where it is put', async ({ page }) => {
		await page.goto(HOME);
		const ui = manager(page);
		const before = await ui.pill.boundingBox();
		await ui.pill.focus();
		for (let i = 0; i < 5; i++) {
			await page.keyboard.press('Alt+Shift+ArrowLeft');
		}
		const after = await ui.pill.boundingBox();
		expect((before?.x ?? 0) - (after?.x ?? 0)).toBeGreaterThan(150);
		await page.reload();
		const again = await manager(page).pill.boundingBox();
		expect(Math.abs((again?.x ?? 0) - (after?.x ?? 0))).toBeLessThan(3);
	});

	test('a click on the manager is no click of a visitor', async ({ page }) => {
		await page.goto(HOME);
		const ui = manager(page);
		await flush(page);
		const cells = async () => (await report(page, 'r=heat&kind=1&path=' + encodeURIComponent(HOME_PATH))).total;
		const before = await cells();
		await ui.pill.click();
		await ui.item('Open the tray').click();
		await page.evaluate(() => /** @type {any} */ (window).PradoAnalytics.flush());
		await page.waitForTimeout(300);
		expect(await cells()).toBe(before);
	});
});

test.describe('dashboard', () => {
	test('the reports are drawn and a row filters them', async ({ page }) => {
		// A visit to report on, whatever the database held.
		await page.goto(HOME);
		await page.goto(DASHBOARD);
		const board = page.locator('[data-prado-analytics-dashboard]');
		await expect(board.locator('.tile')).toHaveCount(8);
		await expect(board.locator('.tile').first()).toContainText('Visitors');
		await expect(board.getByRole('img', { name: /Line chart of visitors and page views/ })).toBeVisible();
		await expect(board.getByRole('heading', { name: 'Pages', exact: true })).toBeVisible();
		await expect(board.getByRole('heading', { name: 'Web vitals' })).toBeVisible();
		await board.getByRole('button', { name: 'Show table' }).click();
		await expect(board.getByRole('columnheader', { name: 'Page views' })).toBeVisible();
		await board.getByRole('button', { name: HOME_PATH, exact: true }).first().click();
		await expect(board.locator('.chip')).toContainText(HOME_PATH);
		await board.locator('.chip').click();
		await expect(board.locator('.chip')).toHaveCount(0);
	});

	test('the range select loads another range', async ({ page }) => {
		await page.goto(DASHBOARD);
		const board = page.locator('[data-prado-analytics-dashboard]');
		await expect(board.locator('.tile')).toHaveCount(8);
		const loaded = page.waitForResponse((response) => response.url().includes('r=overview') && response.url().includes('range=today'));
		await board.getByLabel('Date range').selectOption('today');
		expect((await loaded).status()).toBe(200);
		await expect(board.locator('h2', { hasText: 'by hour' })).toBeVisible();
	});

	test('the dashboard page is not recorded', async ({ page }) => {
		await page.goto(DASHBOARD);
		expect(await page.evaluate(() => typeof /** @type {any} */ (window).PradoAnalyticsConfig)).toBe('undefined');
	});
});
