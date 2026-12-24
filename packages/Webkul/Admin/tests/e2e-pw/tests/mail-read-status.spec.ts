import { expect, test } from "../fixtures/AdminFixtures";

test("switching inbox read status clears the previous bulk selection", async ({ adminPage }) => {
    // Use the real grid columns and actions, even when the test inbox is empty.
    await adminPage.route("**/admin/mail/inbox?*", async (route) => {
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

    await adminPage.goto("admin/mail/inbox");

    const selectAll = adminPage.locator('label[for="mass_action_select_all_records"]');
    const selected = adminPage.getByText("1 Items Selected", { exact: true });

    async function filterBy(status: "Read" | "Unread") {
        await adminPage.getByText("Filter", { exact: true }).click();
        await adminPage.getByText("Read Status", { exact: true }).locator("../..").getByRole("button").click();
        await adminPage.getByText(status, { exact: true }).click();
        await adminPage.getByRole("button", { name: "Apply Filters" }).click();
    }

    await filterBy("Read");
    await expect(adminPage.getByText("New message", { exact: true }).first()).toBeHidden();
    await selectAll.click();
    await expect(selected).toBeVisible();

    await filterBy("Unread");
    await expect(adminPage.getByText("New message", { exact: true }).first()).toBeVisible();
    await expect(selected).toBeHidden();
    await selectAll.click();
    await expect(selected).toBeVisible();
});
