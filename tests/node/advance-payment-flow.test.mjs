import assert from "node:assert/strict";
import fs from "node:fs/promises";
import path from "node:path";
import test from "node:test";
import AxeBuilder from "@axe-core/playwright";
import { chromium, expect } from "@playwright/test";

test("advance dues preview and receipt work at desktop and mobile widths", async () => {
  const root = path.resolve("public/build");
  const manifest = JSON.parse(
    await fs.readFile(path.join(root, "manifest.json"), "utf8"),
  );
  const entry = manifest["resources/js/app.ts"];
  const base = "https://qar.test";
  const routePath = "/cooperative/dues/advance";
  const allocations = Array.from({ length: 6 }, (_, index) => ({
    period: `2027-0${index + 1}`,
    status: "NEW",
    amount_cents: 10000000,
    paid_cents: 0,
    remaining_cents: 10000000,
  }));
  const shared = {
    auth: {
      user: { id: 1, name: "Operator Test", email: "operator@example.test" },
      roles: ["Admin Koperasi"],
      permissions: ["manage_cooperative_dues", "manage_cooperative_payment"],
    },
    errors: {},
    flash: {},
    appVersion: "1.1.0",
    sidebarOpen: false,
    is_global: false,
    current_organization_id: "org-1",
    organizations: [{ id: "org-1", name: "Koperasi Test", code: "TEST" }],
  };
  const browser = await chromium.launch({
    ...(process.env.CI ? {} : { channel: "chrome" }),
    headless: true,
  });
  try {
    for (const width of [1440, 390]) {
      const context = await browser.newContext({
        viewport: { width, height: 1000 },
      });
      await context.addCookies([
        { name: "XSRF-TOKEN", value: "synthetic-csrf", url: base },
      ]);
      const page = await context.newPage();
      const errors = [];
      let posted = 0;
      page.on("pageerror", (error) => errors.push(error.message));
      await page.route("**/*", async (route) => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.pathname.startsWith("/images/")) {
          const publicRoot = path.resolve("public");
          const file = path.resolve(publicRoot, `.${url.pathname}`);
          assert.ok(file.startsWith(publicRoot + path.sep));
          return route.fulfill({
            status: 200,
            contentType: file.endsWith(".svg") ? "image/svg+xml" : "image/png",
            body: await fs.readFile(file),
          });
        }
        if (url.pathname.startsWith("/build/")) {
          const file = path.resolve("public", `.${url.pathname}`);
          assert.ok(file.startsWith(root + path.sep));
          const contentType = file.endsWith(".js")
            ? "text/javascript"
            : file.endsWith(".css")
              ? "text/css"
              : "application/octet-stream";
          return route.fulfill({
            status: 200,
            contentType,
            body: await fs.readFile(file),
          });
        }
        if (url.pathname === `${routePath}/preview`) {
          const data = request.postDataJSON();
          assert.equal(Number(data.months), 6);
          assert.equal(data.start_period, "2027-01");
          assert.equal(request.headers()["x-xsrf-token"], "synthetic-csrf");
          return route.fulfill({
            json: {
              rows: allocations,
              total_cents: 60000000,
              snapshot: "a".repeat(64),
              outside_open_invoices: 1,
            },
          });
        }
        if (
          request.method() === "POST" &&
          url.pathname.replace(/\/$/, "") === routePath
        ) {
          posted++;
          const data = request.postData() ?? "";
          assert.ok(data.includes("600000.00"));
          assert.ok(data.includes("2026-12-20"));
          // Return the final Inertia page directly in this transport fixture.
          // Laravel redirect behavior is covered by the PHP feature tests.
        }
        const receipt =
          url.pathname === `${routePath}/7` || request.method() === "POST";
        const payload = {
          component: receipt
            ? "Cooperative/Dues/AdvanceReceipt"
            : "Cooperative/Dues/Advance",
          url: url.pathname,
          version: null,
          props: {
            ...shared,
            ...(receipt
              ? {
                  group: {
                    id: 7,
                    status: "APPROVED",
                    paid_at: "2026-12-20",
                    amount: "600000.00",
                    start_period: "2027-01",
                    months: 6,
                    payment_method: "CASH",
                    reference_no: null,
                    cancellation_reason: null,
                    member: { name: "Anggota Test", member_no: "KJY-001" },
                    allocations,
                    payments: [],
                  },
                  canCancel: false,
                  hasProof: false,
                }
              : {
                  members: [
                    { id: 1, name: "Anggota Test", member_no: "KJY-001" },
                  ],
                  types: [{ id: 1, name: "Simpanan Wajib" }],
                  groups: { data: [], links: [] },
                  search: "",
                }),
          },
        };
        if (request.headers()["x-inertia"])
          return route.fulfill({
            json: payload,
            headers: { "X-Inertia": "true" },
          });
        const encoded = JSON.stringify(payload)
          .replaceAll("&", "&amp;")
          .replaceAll("'", "&#39;")
          .replaceAll('"', "&quot;");
        const css = (entry.css ?? [])
          .map((file) => `<link rel="stylesheet" href="/build/${file}">`)
          .join("");
        return route.fulfill({
          contentType: "text/html",
          body: `<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1">${css}</head><body><div id="app" data-page="${encoded}"></div><script type="module" src="/build/${entry.file}"></script></body></html>`,
        });
      });
      await page.goto(`${base}${routePath}`);
      await page.getByLabel("Anggota", { exact: true }).selectOption("1");
      await page.getByLabel("Jenis iuran", { exact: true }).selectOption("1");
      await page.getByLabel("Bulan awal", { exact: true }).fill("2027-01");
      await page
        .getByRole("button", { name: "Preview alokasi", exact: true })
        .click();
      await expect(
        page.getByRole("heading", { name: "Konfirmasi penerimaan" }),
      ).toBeVisible();
      await expect(
        page.getByText("Ada 1 tagihan belum lunas di luar rentang.", {
          exact: false,
        }),
      ).toBeVisible();
      await page.getByLabel("Tanggal uang diterima").fill("2026-12-20");
      const accessibility = await new AxeBuilder({ page })
        .include("form")
        .analyze();
      assert.deepEqual(
        accessibility.violations.map((value) => value.id),
        [],
      );
      await fs.mkdir("storage/app/private/advance-ui", { recursive: true });
      await page.screenshot({
        path: `storage/app/private/advance-ui/preview-${width}.png`,
        fullPage: true,
      });
      assert.equal(
        await page.evaluate(
          () => document.documentElement.scrollWidth > innerWidth + 1,
        ),
        false,
      );
      await page
        .getByRole("button", {
          name: "Konfirmasi uang diterima dan lunasi periode",
          exact: true,
        })
        .click();
      await expect(
        page.getByRole("heading", { name: "Bukti kelompok pembayaran AP-7" }),
      )
        .toBeVisible()
        .catch(async (error) => {
          throw new Error(
            JSON.stringify({
              url: page.url(),
              posted,
              errors,
              body: (await page.locator("body").innerText()).slice(-1600),
              failure: error.message,
            }),
          );
        });
      await expect(
        page.locator("article").getByText("Total penerimaan", { exact: false }),
      ).toContainText("600.000");
      assert.equal(posted, 1);
      await page.screenshot({
        path: `storage/app/private/advance-ui/receipt-${width}.png`,
        fullPage: true,
      });
      assert.deepEqual(errors, []);
      await context.close();
    }
  } finally {
    await browser.close();
  }
});
