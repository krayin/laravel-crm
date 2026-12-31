import type { Page } from "@playwright/test";
import { expect, test } from "../fixtures/AdminFixtures";

test.beforeEach(async ({ adminPage }) => {
    // Keep the real column definitions and actions, even when the test mailbox is empty.
    await adminPage.route(/\/admin\/mail\/(inbox|trash)\?/, async (route) => {
        const response = await route.fetch();
        const grid = await response.json();
        const status = new URL(route.request().url()).searchParams.get("filters[is_read]");
        const messages = [
            { id: 1, subject: "Opened message", is_read: 1 },
            { id: 2, subject: "New message", is_read: 0 },
        ];

        grid.records = messages
            .filter(message => status === null || String(message.is_read) === status)
            .map(message => ({ ...message, name: "Sender", reply: "Body", tags: [], actions: [] }));

        await route.fulfill({ response, json: grid });
    });
});

async function chooseStatus(page: Page, status: "Read" | "Unread") {
    await page.getByText("Filter", { exact: true }).click();
    await page.getByText("Read Status", { exact: true }).locator("../..").getByRole("button").click();
    await page.getByText(status, { exact: true }).click();
}

async function selectReadMessages(page: Page) {
    await page.goto("admin/mail/inbox");
    await chooseStatus(page, "Read");
    await page.getByRole("button", { name: "Apply Filters" }).click();
    await page.locator('label[for="mass_action_select_all_records"]').click();
    await expect(page.getByText("1 Items Selected", { exact: true })).toBeVisible();
}

test("switching inbox read status clears the previous bulk selection", async ({ adminPage }) => {
    await selectReadMessages(adminPage);
    await chooseStatus(adminPage, "Unread");
    await adminPage.getByRole("button", { name: "Apply Filters" }).click();

    const selected = adminPage.getByText("1 Items Selected", { exact: true });
    await expect(adminPage.getByText("New message", { exact: true }).first()).toBeVisible();
    await expect(selected).toBeHidden();
    await adminPage.locator('label[for="mass_action_select_all_records"]').click();
    await expect(selected).toBeVisible();
});

test("mobile mail cards omit hidden filter columns", async ({ adminPage }) => {
    await adminPage.setViewportSize({ width: 390, height: 844 });
    await adminPage.goto("admin/mail/inbox");

    await expect(adminPage.getByText("Subject:", { exact: true })).toHaveCount(2);
    await expect(adminPage.getByText("Read Status:", { exact: true })).toHaveCount(0);
});

test("closing the drawer without applying keeps the read filter and selection when sorting", async ({ adminPage }) => {
    await selectReadMessages(adminPage);
    await chooseStatus(adminPage, "Unread");
    await adminPage.getByText("Filters", { exact: true }).locator("../..").locator(".icon-cross-large").click();

    const sorting = adminPage.waitForResponse(response =>
        new URL(response.url()).searchParams.get("sort[column]") === "subject"
    );
    await adminPage.locator(".row").getByText("Subject", { exact: true }).click();

    expect(new URL((await sorting).url()).searchParams.get("filters[is_read]")).toBe("1");
    await expect(adminPage.locator('input[name="mass_action_select_record_1"]').first()).toBeChecked();
    await expect(adminPage.getByText("New message", { exact: true }).first()).toBeHidden();
    await expect(adminPage.getByText("1 Items Selected", { exact: true })).toBeVisible();
});

test("searching Trash clears the previous bulk selection", async ({ adminPage }) => {
    await adminPage.goto("admin/mail/trash");
    await adminPage.locator('label[for="mass_action_select_all_records"]').click();
    const selected = adminPage.getByText("2 Items Selected", { exact: true });
    await expect(selected).toBeVisible();

    const search = adminPage.locator('.toolbarLeft input[name="search"]');
    await search.fill("New message");
    await Promise.all([
        adminPage.waitForResponse(response => response.url().includes("/admin/mail/trash?")),
        search.press("Enter"),
    ]);
    await expect(selected).toBeHidden();
});
