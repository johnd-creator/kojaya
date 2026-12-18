// Exercise the production bundle without a server, credentials or a database.
import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import { chromium, expect } from "@playwright/test";

const entry = JSON.parse(fs.readFileSync("public/build/manifest.json"))[
  "resources/js/app.ts"
];
const browser = await chromium.launch({
  channel: process.env.UX_BROWSER || undefined,
});
const member = {
  id: 1,
  name: "Anggota Uji",
  member_no: "TEST-1",
  validation_status: "ACTIVE",
};
const payment = {
  id: 11,
  member,
  status: "PENDING",
  payment_method: "TRANSFER",
  amount: 278000,
  paid_at: "2026-01-15",
};
const product = {
  id: 1,
  name: "Kopi",
  stock: 10,
  sale_price: 27500,
  sku: "TEST-1",
  barcode: null,
  image_url: null,
  pos_category_id: null,
};
const summary = {
  total_activities: 2,
  total_amount: 12345678901,
  pos_count: 1,
  payment_count: 1,
  savings_balance: 800000,
  loan_outstanding: 50000,
  points_balance: 5,
  monthly_sales: 100000,
  today_sales: 25000,
};
const screens = {
  Dashboard: "/dashboard",
  "auth/Login": "/login",
  "Kojayaku/Transactions": "/member/transactions",
  "Kojayaku/Dashboard": "/member",
  "Cooperative/Payments/Index": "/cooperative/payments",
  "Cooperative/Loans/Show": "/cooperative/loans/1",
  "Cooperative/Members/Index": "/cooperative/members",
  "Cooperative/Loans/Create": "/cooperative/loans/create",
  "Cooperative/Pos/Register": "/cooperative/pos",
  "Cooperative/Pos/Shifts/Index": "/cooperative/pos/shifts",
  "Cooperative/StoreCredit/Transfers": "/cooperative/store-credit-transfers",
  "Cooperative/Reports": "/cooperative/reports",
};
async function check(component, url, width) {
  const ctx = await browser.newContext({
    viewport: { width, height: width === 320 ? 568 : 900 },
  });
  const page = await ctx.newPage();
  page.setDefaultTimeout(4500);
  const errors = [];
  const submissions = [];
  page.on("pageerror", (error) => errors.push(error.message));
  const props = {
    dashboard: {
      workspace: "admin-koperasi",
      generated_at: "2026-12-18T08:00:00+07:00",
      organization: { name: "Koperasi Uji" },
      summary: {
        today_sales: 75000,
        today_transactions: 2,
        pending_payments: 2,
        unpaid_dues_amount: 300000,
        low_stock_products: 1,
      },
      work_queue: {
        pending_members: 0,
        revision_members: 0,
        pending_payments: 2,
        unpaid_dues: 3,
        low_stock_products: 1,
      },
      collections: {
        period: "2026-12",
        total_due: 1000000,
        paid: 700000,
        outstanding: 300000,
        collection_rate: 70,
        pending_payment_amount: 250000,
      },
    },
    appVersion: "test",
    auth: {
      user: component === "auth/Login" ? null : member,
      roles: [component.startsWith("Kojayaku") ? "Anggota" : "Admin Koperasi"],
      permissions: ["manage_cooperative_payment", "view_cooperative_payment"],
    },
    csrf_token: "test",
    flash: {},
    errors: {},
    sidebarOpen: true,
    canResetPassword: true,
    googleSsoEnabled: false,
    payments: {
      data: [payment, { ...payment, id: 12, amount: 22000 }],
      total: 2,
      links: [],
      current_page: 1,
      last_page: 1,
    },
    members:
      component === "Cooperative/Members/Index"
        ? { data: [], total: 0, links: [], current_page: 1, last_page: 1 }
        : [member],
    options: {
      statuses: [{ value: "ACTIVE", label: "Aktif" }],
      validationStatuses: [],
      jenisAnggota: [],
      jenisKelamin: [],
      kategori: [],
      autodebet: [],
    },
    stats: { total: 0, active: 0, inactive: 0, alb: 0 },
    loan: {
      id: 1,
      status: width === 1440 ? "MANAGER_APPROVED" : "APPLIED",
      member,
      principal_amount: 4000000,
      total_amount: 4100000,
      installments: [],
      payments: [],
    },
    approvalLogs: [],
    member,
    contributionTypes: [],
    filters: {},
    canApprovePayments: true,
    products: [product],
    categories: [],
    summary,
    loanTypes: [{ id: 1, name: "Reguler" }],
    transactions: {
      data: [
        {
          id: "receipt-1",
          source: "pos",
          title: "Belanja koperasi",
          subtitle: "KOJAYA-20261218-0001",
          occurred_at: "2026-12-18T08:00:00+07:00",
          status: "COMPLETED",
          amount: summary.total_amount,
          line_items: [
            {
              name: "Barang persediaan",
              quantity: 1,
              amount: summary.total_amount,
            },
          ],
          payment_methods: ["CASH"],
        },
      ],
      total: 1,
      current_page: 1,
      last_page: 1,
    },
    recentTransactions: [
      {
        id: "payment-1",
        title: "Setoran bulanan",
        amount: "123456",
        occurred_at: "2026-12-15T10:00:00+07:00",
      },
    ],
    recentLoans: [],
    is_active_member: true,
    can_access_financial_features: true,
    can_preview_financial_summary: true,
    onboarding_completeness: {
      is_complete: true,
      missing: [],
      progress_percent: 100,
    },
  };
  if (component === "Cooperative/Reports") {
    props.history = {
      generated_at: "2026-12-18T09:00:00+07:00",
      days: Array.from({ length: 60 }, (_, i) => ({
        day: new Date(Date.UTC(2026, 9, 20 + i)).toISOString().slice(0, 10),
        revenue: String(((i % 8) + 2) * 25000),
        deposits: "10000",
        withdrawals: "5000",
      })),
      aging: ["150000", "100000", "25000"],
      shu: [],
    };
  }
  if (component === "Cooperative/Loans/Show" && width !== 320) {
    props.auth.roles = [
      width === 1440 ? "Pengurus Koperasi" : "Manajer Koperasi",
    ];
    props.auth.permissions = [
      width === 1440 ? "approve_cooperative_loan" : "review_cooperative_loan",
    ];
  }
  if (component === "Dashboard") {
    props.auth.permissions.push(
      "manage_pos_products",
      "access_cooperative_pos",
      "manage_cooperative_dues",
    );
    if (width === 1440) props.auth.permissions.push("view_cooperative_report");
  }
  if (component === "Cooperative/Pos/Shifts/Index") {
    props.openShift = {
      id: 42,
      shift_no: "TEST-42",
      shift_date: "2026-01-15",
      opened_at: "2026-01-15T08:00:00+07:00",
      opening_cash: "123000.00",
    };
    props.locations = [];
    props.shifts = { data: [] };
  }
  if (component === "Cooperative/StoreCredit/Transfers") {
    props.transfers = {
      data: [
        {
          id: 42,
          amount: 25000,
          status: "pending",
          status_label: "Menunggu",
          created_at: "2026-01-15T08:00:00+07:00",
          account: { member: { full_name: member.name } },
        },
      ],
      links: [],
    };
  }
  const state = JSON.stringify({ component, url, version: null, props })
    .replaceAll("&", "&amp;")
    .replaceAll('"', "&quot;");
  await ctx.route("**/*", (r) => {
    const p = new URL(r.request().url()).pathname;
    if (
      r.request().method() === "POST" &&
      [
        "/cooperative/store-credit-transfers/42/process",
        "/cooperative/pos/shifts/42/close",
      ].includes(p)
    ) {
      submissions.push({ path: p, data: r.request().postDataJSON() });
      return r.fulfill({
        headers: { "X-Inertia": "true" },
        json: { component, url, version: null, props },
      });
    }
    if (r.request().method() !== "GET") {
      errors.push("Unexpected submission " + p);
      return r.abort();
    }
    if (p.startsWith("/build/") || p.startsWith("/images/")) {
      const f = path.resolve("public", p.slice(1));
      if (!fs.existsSync(f)) return r.abort();
      return r.fulfill({ path: f });
    }
    if (p === "/cooperative/loans/calculator") {
      assert.equal(r.request().headers()["x-inertia-partial-data"], "preview");
      return r.fulfill({
        json: {
          component: "Cooperative/Loans/Calculator",
          props: {
            preview: {
              installment_amount: 99000,
              total_interest_amount: 188000,
              admin_fee: 10000,
              total_amount: 1188000,
            },
          },
        },
      });
    }
    if (p !== url)
      return r.fulfill({ json: { data: [], meta: { unread_count: 0 } } });
    return r.fulfill({
      contentType: "text/html",
      body: `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1">${(entry.css || []).map((f) => '<link rel="stylesheet" href="/build/' + f + '">').join("")}</head><body><div id="app" data-page="${state}"></div><script type="module" src="/build/${entry.file}"></script></body></html>`,
    });
  });
  try {
    await page.goto("https://kojaya.test" + url);
    await page
      .locator("#app")
      .getByRole("button")
      .first()
      .waitFor({ state: "attached" });
    await page.evaluate(() => document.fonts.ready);
    const button = (name) => page.getByRole("button", { name, exact: true });
    if (process.env.UX_SCREENSHOTS === "1") {
      await page.screenshot({
        path:
          "test-results/workspace-ux/" +
          component.replaceAll("/", "-") +
          "-" +
          width +
          ".png",
        animations: "disabled",
      });
    }
    if (component === "Cooperative/StoreCredit/Transfers") {
      const approve = width === 1440;
      await button(approve ? "Setujui" : "Tolak").click();
      await expect
        .poll(() => submissions)
        .toEqual([
          {
            path: url + "/42/process",
            data: approve
              ? { decision: "approve" }
              : { decision: "reject", rejection_reason: "" },
          },
        ]);
    } else if (component === "Cooperative/Pos/Shifts/Index") {
      await button("Tutup Shift").click();
      await expect(page.getByLabel("Kas Dihitung")).toHaveValue("123000");
      await button("Konfirmasi").click();
      await expect
        .poll(() => submissions)
        .toEqual([
          {
            path: url + "/42/close",
            data: { closing_cash: 123000, notes: "" },
          },
        ]);
    } else {
      assert.deepEqual(submissions, []);
    }
    if (component === "Dashboard") {
      await expect(
        page.getByText(/Prioritas Hari Ini · 3 kategori/),
      ).toBeVisible();
      const reports = page.getByRole("link", { name: "Laporan", exact: true });
      if (width === 1440)
        await expect(reports.first()).toHaveAttribute(
          "href",
          /cooperative\/reports/,
        );
      else await expect(reports).toHaveCount(0);
    }
    if (component === "Cooperative/Loans/Show") {
      const final = button("Setujui sebagai Pengurus");
      const review = button("Catat peninjauan Manajer");
      if (width !== 1440) await expect(final).toHaveCount(0);
      if (width !== 390) await expect(review).toHaveCount(0);
      if (width !== 320) {
        await (width === 1440 ? final : review).click();
        await expect(page.getByRole("dialog")).toContainText("4.000.000");
        await button("Batal").click();
      }
    }
    if (component === "Cooperative/Members/Index") {
      await expect(
        page.getByLabel("Cari anggota", { exact: true }),
      ).toBeVisible();
      if (width < 640)
        await page.getByRole("button", { name: /Filter anggota/ }).click();
      await expect(
        page.locator("#member-filters").getByRole("combobox").first(),
      ).toBeVisible();
    }
    if (component === "auth/Login")
      await button("Masuk").scrollIntoViewIfNeeded();
    if (component === "Kojayaku/Transactions") {
      const amount = page.getByText(/12\.345\.678\.901/).first();
      await expect(amount).toBeVisible();
      assert(await amount.evaluate((e) => e.scrollWidth <= e.clientWidth + 1));
      const activity = page.getByRole("button", { name: /Belanja koperasi/ });
      await activity.click();
      await expect(page.getByText("Barang persediaan")).toBeVisible();
      assert(
        await activity.evaluate((e) => e.scrollWidth <= e.clientWidth + 1),
      );
      assert(
        await page
          .locator("table:visible")
          .first()
          .evaluate((e) => e.offsetWidth <= e.parentElement.clientWidth + 1),
      );
    }
    if (component === "Kojayaku/Dashboard") {
      await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
      await button("Sembunyikan nominal").click();
      await expect(page.getByText(/123\.456/)).toHaveCount(0);
      await expect(page.getByText(/800\.000/)).toHaveCount(0);
      await button("Tampilkan nominal").click();
      await expect(page.getByText(/123\.456/)).toBeVisible();
      await expect(page.getByText(/800\.000/).first()).toBeVisible();
    }
    if (component === "Cooperative/Payments/Index") {
      if (width >= 1024) {
        await page.keyboard.press("Control+k");
        const favorite = page
          .getByRole("button", { name: /^Favorit / })
          .first();
        await favorite.click();
        await expect(favorite).toHaveAttribute("aria-pressed", "true");
        await page.getByLabel("Nama menu").fill("zzzz");
        await expect(page.getByText(/Menu tidak ditemukan/)).toBeVisible();
        await page.keyboard.press("Escape");
        await page.locator("summary:visible").first().click();
        await page.getByLabel("Baris rapat").click();
      } else {
        await page.getByRole("button", { name: /Cari dan filter/ }).click();
        await expect(page.locator("#payment-filter-search")).toBeVisible();
      }
      await page
        .getByRole("button", { name: "Setujui pembayaran" })
        .first()
        .click();
      await expect(page.getByRole("dialog")).toContainText("278.000");
      await button("Batal").click();
      await page
        .getByRole("checkbox", { name: /Pilih (baris|pembayaran)/ })
        .first()
        .check();
      await button("Setujui 1 terpilih").click();
      await expect(page.getByRole("dialog")).toContainText("278.000");
      await button("Batal").click();
      await page
        .getByRole("checkbox", { name: /Pilih (baris|pembayaran)/ })
        .nth(1)
        .check();
      await button("Setujui 2 terpilih").click();
      await expect(page.getByRole("dialog")).toContainText("300.000");
      await page.getByText("Rincian pembayaran", { exact: true }).click();
      await expect(page.getByRole("dialog").getByRole("listitem")).toHaveCount(
        2,
      );
      await button("Batal").click();
    }
    if (component === "Cooperative/Loans/Create") {
      for (const select of await page.getByRole("combobox").all())
        await select.selectOption({ index: 1 });
      await expect(page.getByText("Simulasi angsuran")).toBeVisible();
      await button("Tinjau Pengajuan").click();
      await expect(page.getByRole("dialog")).toContainText("99.000");
      await expect(page.getByRole("dialog")).toContainText("1.000.000");
      await button("Batal").click();
    }
    if (component === "Cooperative/Pos/Register") {
      if (width === 1440) {
        await button("Layar penuh").click();
        await expect(button("Keluar layar penuh")).toHaveAttribute(
          "aria-pressed",
          "true",
        );
        await button("Keluar layar penuh").click();
        await expect(button("Layar penuh")).toHaveAttribute(
          "aria-pressed",
          "false",
        );
      }
      for (const [key, id] of [
        ["F2", "pos-search"],
        ["F4", "pos-member"],
        ["F8", "pos-cash"],
      ]) {
        await page.keyboard.press(key);
        await expect(page.locator("#" + id)).toBeFocused();
      }
      await page.getByText("Kopi", { exact: true }).first().click();
      await button("Uang pas").click();
      await expect(page.locator("#pos-cash")).toHaveValue("27500");
    }
    if (component === "Cooperative/Reports") {
      await expect(
        page.getByText("Nilai awal tagihan belum lunas"),
      ).toBeVisible();
      await expect(page.getByText("25%")).toBeVisible();
      await page.getByLabel("Periode tren").selectOption("30");
      await page
        .getByRole("button", { name: /Kredit simpanan/ })
        .first()
        .click();
      await expect(
        page.getByText("Periode sebelumnya", { exact: false }),
      ).toContainText("300.000");
      await page.getByText("Rincian per hari").click();
      await expect(page.locator("tbody tr")).toHaveCount(30);
      const [csv] = await Promise.all([
        page.waitForEvent("download"),
        button("Unduh CSV").click(),
      ]);
      assert.match(
        fs.readFileSync(await csv.path(), "utf8"),
        /2026-12-18,\d+,10000,5000/,
      );
    }
    assert(
      await page.evaluate(
        () => document.documentElement.scrollWidth <= innerWidth + 1,
      ),
      "horizontal overflow",
    );
    assert.deepEqual(errors, []);
    console.log("PASS", component, width);
  } catch (error) {
    console.error(
      "FAIL",
      component,
      width,
      errors,
      error.message.slice(0, 420),
    );
    process.exitCode = 1;
  } finally {
    await ctx.close();
  }
}
try {
  for (const width of [320, 390, 1440])
    await Promise.all(
      Object.entries(screens).map(([component, url]) =>
        check(component, url, width),
      ),
    );
} finally {
  await browser.close();
}
