<script setup lang="ts">
import { Link, usePage } from "@inertiajs/vue3";
import {
  BarChart3,
  BookOpen,
  FileSearch,
  LayoutGrid,
  BriefcaseBusiness,
  UserPlus,
  Database,
  FileText,
  Wrench,
  Warehouse,
  ShoppingCart,
  Users,
  Wallet,
  WalletCards,
  Store,
  Boxes,
  CreditCard,
  Gift,
  ReceiptText,
  ClipboardCheck,
  UserRound,
} from "lucide-vue-next";
import { computed } from "vue";
import { index as assetsIndex } from "@/actions/App/Http/Controllers/AssetController";
import {
  index as attendancesIndex,
  selfService as attendancesSelfService,
} from "@/actions/App/Http/Controllers/AttendanceController";
import { index as clientsIndex } from "@/actions/App/Http/Controllers/ClientController";
import { index as departmentsIndex } from "@/actions/App/Http/Controllers/DepartmentController";
import { index as employeesIndex } from "@/actions/App/Http/Controllers/EmployeeController";
import { index as invoicesIndex } from "@/actions/App/Http/Controllers/InvoiceController";
import { index as jobGradesIndex } from "@/actions/App/Http/Controllers/JobGradeController";
import { index as orgsIndex } from "@/actions/App/Http/Controllers/OrganizationController";
import { index as payrollsIndex } from "@/actions/App/Http/Controllers/PayrollController";
// import { index as pettyCashIndex } from '@/actions/App/Http/Controllers/PettyCashAccountController'; // TODO: Controller exists but no routes yet
import { index as positionsIndex } from "@/actions/App/Http/Controllers/PositionController";
import { index as projectsIndex } from "@/actions/App/Http/Controllers/ProjectController";
import { index as reimbursementsIndex } from "@/actions/App/Http/Controllers/ReimbursementController";
import { index as rolesIndex } from "@/actions/App/Http/Controllers/RoleController";
import { index as salaryStructuresIndex } from "@/actions/App/Http/Controllers/SalaryStructureController";
import { index as sparePartsIndex } from "@/actions/App/Http/Controllers/SparePartController";
import { index as usersIndex } from "@/actions/App/Http/Controllers/UserController";
import { index as warehousesIndex } from "@/actions/App/Http/Controllers/WarehouseController";
import { index as workOrdersIndex } from "@/actions/App/Http/Controllers/WorkOrderController";
import AppVersion from "@/components/AppVersion.vue";
// import { index as workShiftsIndex } from '@/actions/App/Http/Controllers/WorkShiftController'; // TODO: Controller exists but no routes yet
import NavFooter from "@/components/NavFooter.vue";
import NavMain from "@/components/NavMain.vue";
import NavUser from "@/components/NavUser.vue";
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
} from "@/components/ui/sidebar";
import {
  isAdminNavigationExperience,
  isPlatformExperience,
  resolveEffectiveExperience,
  roleExperienceNavigationLabel,
} from "@/lib/role-experience";
import { dashboard } from "@/routes";
import { index as cooperativeDuesIndex } from "@/routes/cooperative/dues";
import { index as cooperativeLedgerIndex } from "@/routes/cooperative/ledger";
import { index as cooperativeLoanTypesIndex } from "@/routes/cooperative/loan-types";
import {
  calculator as cooperativeLoansCalculator,
  index as cooperativeLoansIndex,
} from "@/routes/cooperative/loans";
import { index as cooperativeMembersIndex } from "@/routes/cooperative/members";
import { index as cooperativeMembersResignationsIndex } from "@/routes/cooperative/members/resignations";
import {
  dashboard as operatorDashboard,
  closing as operatorClosing,
} from "@/routes/cooperative/operator";
import { index as cooperativePaymentsIndex } from "@/routes/cooperative/payments";
import { index as cooperativePointsIndex } from "@/routes/cooperative/points";
import { index as cooperativePosIndex } from "@/routes/cooperative/pos";
import { index as cooperativePosCoffeeOrdersIndex } from "@/routes/cooperative/pos/coffee-orders";
import { index as cooperativePosReportsIndex } from "@/routes/cooperative/pos/reports";
import { index as cooperativePosShuIndex } from "@/routes/cooperative/pos/shu";
import { index as cooperativePosTransactionsIndex } from "@/routes/cooperative/pos/transactions";
import { index as cooperativePosCategoriesIndex } from "@/routes/cooperative/pos-categories";
import { index as cooperativePosProductsIndex } from "@/routes/cooperative/pos-products";
import { index as cooperativeRedemptionsIndex } from "@/routes/cooperative/redemptions";
import { index as cooperativeReportsIndex } from "@/routes/cooperative/reports";
import { index as cooperativeRewardsIndex } from "@/routes/cooperative/rewards";
import { index as cooperativeSavingsWithdrawalsIndex } from "@/routes/cooperative/savings/withdrawals";
import { index as cooperativeShuIndex } from "@/routes/cooperative/shu";
import {
  index as cooperativeStoreCreditIndex,
  report as cooperativeStoreCreditReport,
} from "@/routes/cooperative/store-credit";
import { index as cooperativeStoreCreditTransfersIndex } from "@/routes/cooperative/store-credit/transfers";
import { storeAccount as memberStoreAccount } from "@/routes/member";
import type { NavItem } from "@/types";
import AppLogo from "./AppLogo.vue";
import MenuSearch from "./MenuSearch.vue";

const page = usePage();
const userRoles = computed(() => page.props.auth.roles ?? []);
const userPermissions = computed(() => page.props.auth.permissions ?? []);
const effectiveExperience = computed(() =>
  resolveEffectiveExperience(
    page.props.auth.primary_role,
    userRoles.value,
    userPermissions.value,
  ),
);
const isMember = computed(() => userRoles.value.includes("Anggota"));
const hasNonMemberRole = computed(
  () => isMember.value && userRoles.value.some((r: string) => r !== "Anggota"),
);
const isMemberOnly = computed(() => isMember.value && !hasNonMemberRole.value);
const isSystemAdmin = computed(() =>
  isPlatformExperience(effectiveExperience.value),
);
type MemberAccess = {
  is_active: boolean;
  is_pending_review: boolean;
  can_access_financial_features: boolean;
  can_access_onboarding: boolean;
};
const memberAccess = computed<MemberAccess | null>(() => {
  return (page.props.auth.member_access ?? null) as MemberAccess | null;
});
const canAccess = (permissions?: string | string[]): boolean => {
  // System Admin and Admin Pusat have access to everything
  if (isSystemAdmin.value) {
    return true;
  }

  if (!permissions) {
    return true;
  }

  const required = Array.isArray(permissions) ? permissions : [permissions];

  return required.some((permission) =>
    userPermissions.value.includes(permission),
  );
};
const filterNavByPermission = (items: NavItem[]): NavItem[] =>
  items
    .filter((item) => {
      if ((item as any).memberOnly && !isMember.value) return false;
      return true;
    })
    .map((item) => ({
      ...item,
      items: item.items ? filterNavByPermission(item.items) : undefined,
    }))
    .filter(
      (item) =>
        ((item as any).memberOnly || canAccess(item.permissions)) &&
        (!item.items || item.items.length > 0),
    );

const allNavItems: NavItem[] = [
  {
    title: "Dashboard",
    href: dashboard(),
    icon: LayoutGrid,
  },
  {
    title: "Pengguna",
    href: "#",
    icon: UserPlus,
    items: [
      {
        title: "Organisasi",
        href: orgsIndex().url,
        permissions: "manage_organizations",
      },
      { title: "Daftar pengguna", href: usersIndex().url, permissions: "manage_users" },
      {
        title: "Peran dan hak akses",
        href: rolesIndex().url,
        permissions: "manage_roles",
      },
    ],
  },
  {
    title: "Keanggotaan",
    href: "#",
    icon: Users,
    items: [
      {
        title: "Anggota",
        href: cooperativeMembersIndex().url,
        permissions: ["view_cooperative_member", "view_cooperative_all"],
      },
      {
        title: "Verifikasi / Status",
        href: cooperativeMembersIndex({ query: { status: "PENDING" } }).url,
        permissions: "manage_cooperative_member",
      },
      {
        title: "Pengunduran Diri",
        href: cooperativeMembersResignationsIndex().url,
        permissions: ["view_cooperative_member", "view_cooperative_all"],
      },
    ],
  },
  {
    title: "Iuran & Simpanan",
    href: "#",
    icon: WalletCards,
    items: [
      {
        title: "Tagihan Iuran",
        href: cooperativeDuesIndex().url,
        permissions: "manage_cooperative_dues",
      },
      {
        title: "Pembayaran",
        href: cooperativePaymentsIndex().url,
        permissions: "manage_cooperative_payment",
      },
      {
        title: "Ledger Simpanan",
        href: cooperativeLedgerIndex().url,
        permissions: "view_cooperative_ledger",
      },
      {
        title: "Penarikan Simpanan",
        href: cooperativeSavingsWithdrawalsIndex().url,
        permissions: "view_cooperative_ledger",
      },
      {
        title: "SHU Koperasi",
        href: cooperativeShuIndex().url,
        permissions: "manage_cooperative_shu",
      },
    ],
  },
  {
    title: "Pinjaman",
    href: "#",
    icon: WalletCards,
    items: [
      {
        title: "Pinjaman",
        href: cooperativeLoansIndex().url,
        permissions: "view_cooperative_loan",
      },
      {
        title: "Kalkulator Pinjaman",
        href: cooperativeLoansCalculator().url,
        permissions: "view_cooperative_loan",
      },
      {
        title: "Tipe Pinjaman",
        href: cooperativeLoanTypesIndex().url,
        permissions: "manage_cooperative_loan_types",
      },
    ],
  },
  {
    title: "Saldo Toko",
    href: "#",
    icon: Wallet,
    items: [
      {
        title: "Akun Saldo Toko",
        href: cooperativeStoreCreditIndex().url,
        permissions: "view_store_credit",
      },
      {
        title: "Verifikasi Transfer",
        href: cooperativeStoreCreditTransfersIndex().url,
        permissions: "approve_store_credit_transfer",
      },
      {
        title: "Laporan Saldo Toko",
        href: cooperativeStoreCreditReport().url,
        permissions: "report_store_credit",
      },
    ],
  },
  {
    title: "Poin & Reward",
    href: "#",
    icon: Gift,
    items: [
      {
        title: "Poin Anggota",
        href: "/cooperative/points",
        permissions: "manage_cooperative_points",
      },
      {
        title: "Katalog Reward",
        href: "/cooperative/rewards",
        permissions: "manage_cooperative_rewards",
      },
      {
        title: "Penukaran",
        href: "/cooperative/redemptions",
        permissions: "manage_cooperative_redemption",
      },
    ],
  },
  {
    title: "POS Toko",
    href: "#",
    icon: Store,
    items: [
      {
        title: "Kasir POS",
        href: cooperativePosIndex().url,
        permissions: "access_cooperative_pos",
      },
      {
        title: "Riwayat Transaksi",
        href: cooperativePosTransactionsIndex().url,
        permissions: "access_cooperative_pos",
      },
      {
        title: "Pesanan Kopi",
        href: cooperativePosCoffeeOrdersIndex().url,
        permissions: "access_cooperative_pos",
      },
      {
        title: "Report Penjualan",
        href: cooperativePosReportsIndex().url,
        permissions: "view_pos_reports",
      },
      {
        title: "SHU POS Tahunan",
        href: cooperativePosShuIndex().url,
        permissions: "manage_pos_shu",
      },
    ],
  },
  {
    title: "Persediaan POS",
    href: "#",
    icon: Boxes,
    items: [
      {
        title: "Produk",
        href: cooperativePosProductsIndex().url,
        permissions: "manage_pos_products",
      },
      {
        title: "Kategori",
        href: cooperativePosCategoriesIndex().url,
        permissions: "manage_pos_categories",
      },
      {
        title: "Stok Minimum",
        href: cooperativePosProductsIndex({ query: { low_stock: 1 } }).url,
        permissions: "manage_pos_products",
      },
      {
        title: "Penghitungan Stok",
        href: cooperativePosProductsIndex().url,
        permissions: "manage_pos_products",
      },
    ],
  },
  {
    title: "Operator Koperasi",
    href: "#",
    icon: ClipboardCheck,
    permissions: ["view_cooperative_report", "manage_cooperative_settings"],
    items: [
      {
        title: "Dashboard Operator",
        href: operatorDashboard().url,
        permissions: ["view_cooperative_report", "manage_cooperative_settings"],
      },
      {
        title: "Tutup Periode",
        href: operatorClosing().url,
        permissions: "manage_cooperative_settings",
      },
    ],
  },
  {
    title: "Sumber Daya Manusia",
    href: "#",
    icon: BriefcaseBusiness,
    items: [
      {
        title: "Absensi saya",
        href: attendancesSelfService().url,
        permissions: "access_ess_portal",
      },
      {
        title: "Cuti saya",
        href: "/leaves/self-service",
        permissions: "access_ess_portal",
      },
      {
        title: "Lembur",
        href: "/overtime",
        permissions: [
          "access_ess_portal",
          "view_overtime_all",
          "view_overtime_unit",
        ],
      },
      {
        title: "Rekap absensi",
        href: attendancesIndex().url,
        permissions: ["view_attendance_all", "view_attendance_unit"],
      },
      {
        title: "Persetujuan cuti",
        href: "/leaves",
        permissions: ["view_leave_all", "view_leave_unit", "approve_leave"],
      },
      {
        title: "Penggajian",
        href: payrollsIndex().url,
        permissions: ["view_payroll_all", "view_payroll_unit"],
      },
    ],
  },
  {
    title: "Data induk SDM",
    href: "#",
    icon: Database,
    items: [
      {
        title: "Karyawan",
        href: employeesIndex().url,
        permissions: ["view_employee_all", "view_employee_unit"],
      },
      {
        title: "Departemen",
        href: departmentsIndex().url,
        permissions: "manage_departments",
      },
      {
        title: "Golongan jabatan",
        href: jobGradesIndex().url,
        permissions: "manage_job_grades",
      },
      {
        title: "Jabatan",
        href: positionsIndex().url,
        permissions: "manage_positions",
      },
      {
        title: "Shift kerja",
        href: "/work-shifts",
        permissions: "manage_work_shifts",
      },
      {
        title: "Struktur gaji",
        href: salaryStructuresIndex().url,
        permissions: "manage_salary_structures",
      },
      {
        title: "Jadwal shift",
        href: "/shift-rosters",
        permissions: "manage_shift_rosters",
      },
    ],
  },
  {
    title: "Pembelian",
    href: "#",
    icon: ShoppingCart,
    items: [
      {
        title: "Permintaan pembelian",
        href: "/procurement/purchase-requests",
        permissions: "view_pr_all",
      },
      {
        title: "Pesanan pembelian",
        href: "/procurement/purchase-orders",
        permissions: "view_po_all",
      },
      {
        title: "Penerimaan barang",
        href: "/procurement/grns",
        permissions: "view_grn_all",
      },
      {
        title: "Pemasok",
        href: "/procurement/vendors",
        permissions: "manage_vendors",
      },
    ],
  },
  {
    title: "Manajemen aset",
    href: "#",
    icon: Wrench,
    items: [
      {
        title: "Aset",
        href: assetsIndex().url,
        permissions: ["view_asset_all", "view_asset_unit", "manage_asset"],
      },
      {
        title: "Perintah kerja",
        href: workOrdersIndex().url,
        permissions: [
          "view_work_order_all",
          "view_work_order_unit",
          "manage_work_order",
        ],
      },
    ],
  },
  {
    title: "Proyek",
    href: "#",
    icon: BookOpen,
    items: [
      {
        title: "Semua proyek",
        href: projectsIndex().url,
        permissions: [
          "view_project_all",
          "view_project_unit",
          "manage_project",
        ],
      },
      {
        title: "Klien",
        href: clientsIndex().url,
        permissions: "manage_clients",
      },
    ],
  },
  {
    title: "Keuangan",
    href: "#",
    icon: FileText,
    items: [
      {
        title: "Faktur",
        href: invoicesIndex().url,
        permissions: "view_invoice_all",
      },
      {
        title: "RKAP",
        href: "/budgets",
        permissions: ["view_budget_all", "manage_budget"],
      },
      {
        title: "Kas kecil",
        href: "/petty-cash",
        permissions: "manage_petty_cash",
      },
      {
        title: "Penggantian biaya",
        href: reimbursementsIndex().url,
        permissions: "manage_reimbursement",
      },
      {
        title: "Pembayaran bank massal",
        href: "/finance/bank-batches",
        permissions: "manage_bank_batch",
      },
      {
        title: "Rekonsiliasi bank",
        href: "/finance/bank-reconciliation",
        permissions: "manage_bank_reconciliation",
      },
      {
        title: "Bagan akun",
        href: "/finance/chart-of-accounts",
        permissions: ["view_chart_of_accounts", "manage_chart_of_accounts"],
      },
      {
        title: "Jurnal",
        href: "/finance/journal-entries",
        permissions: "manage_journal_entries",
      },
      {
        title: "Neraca saldo",
        href: "/finance/trial-balance",
        permissions: "view_trial_balance",
      },
      {
        title: "Neraca",
        href: "/finance/balance-sheet",
        permissions: "view_balance_sheet",
      },
      {
        title: "Laba rugi",
        href: "/finance/income-statement",
        permissions: "view_income_statement",
      },
      {
        title: "E-Faktur",
        href: "/finance/efaktur",
        permissions: "manage_efaktur",
      },
      {
        title: "Tutup Periode",
        href: "/finance/closing",
        permissions: "view_balance_sheet",
      },
    ],
  },
  {
    title: "Pengecualian",
    href: "/exceptions",
    permissions: "view_balance_sheet",
  },
  {
    title: "Pergudangan",
    href: "#",
    icon: Warehouse,
    items: [
      {
        title: "Suku cadang",
        href: sparePartsIndex().url,
        permissions: "manage_spare_parts",
      },
      {
        title: "Gudang",
        href: warehousesIndex().url,
        permissions: "manage_warehouses",
      },
    ],
  },
  {
    title: "Laporan",
    href: "/reports",
    icon: BarChart3,
    items: [
      { title: "Laporan ERP", href: "/reports", permissions: "view_reports" },
      {
        title: "Laporan Koperasi",
        href: cooperativeReportsIndex().url,
        permissions: "view_cooperative_report",
      },
    ],
  },
  {
    title: "Log audit",
    href: "/audit-logs",
    icon: FileSearch,
    permissions: "view_audit_logs",
  },
  {
    title: "Kojayaku",
    href: "#",
    icon: LayoutGrid,
    memberOnly: true,
    items: [
      { title: "Dashboard", href: "/member" },
      { title: "Simpanan", href: "/member/savings" },
      { title: "Saldo Toko", href: memberStoreAccount().url },
      { title: "Pinjaman", href: "/member/loans" },
      { title: "Poin Saya", href: "/member/points" },
      { title: "Rewards", href: "/member/rewards" },
      { title: "Aktivitas Keuangan", href: "/member/transactions" },
      { title: "Profil", href: "/member/profile" },
    ],
  },
] as any[];

const footerNavItems: NavItem[] = [
  {
    title: "Pusat Panduan",
    href: "/documentation",
    icon: BookOpen,
  },
];
const adminNavItems = computed<NavItem[]>(() =>
  filterNavByPermission([
    {
      title: "Dashboard",
      href: dashboard(),
      icon: LayoutGrid,
    },
    {
      title: "Keanggotaan",
      href: "#",
      icon: Users,
      items: [
        {
          title: "Data Anggota",
          href: cooperativeMembersIndex().url,
          permissions: ["view_cooperative_member", "view_cooperative_all"],
        },
        {
          title: "Validasi / Status",
          href: cooperativeMembersIndex({
            query: { validation_status: "PENDING" },
          }).url,
          permissions: ["validate_cooperative_member"],
        },
        {
          title: "Pengunduran Diri",
          href: cooperativeMembersResignationsIndex({
            query: { status: "PENDING" },
          }).url,
          permissions: ["review_cooperative_resignation"],
        },
      ],
    },
    {
      title: "Iuran & Simpanan",
      href: "#",
      icon: WalletCards,
      items: [
        {
          title: "Iuran & Tagihan",
          href: cooperativeDuesIndex({
            query: { period_scope: "all", status: "OPEN" },
          }).url,
          permissions: ["manage_cooperative_dues"],
        },
        {
          title: "Pembayaran",
          href: cooperativePaymentsIndex({ query: { status: "PENDING" } }).url,
          permissions: ["manage_cooperative_payment"],
        },
        {
          title: "Ledger Simpanan",
          href: cooperativeLedgerIndex().url,
          permissions: ["view_cooperative_ledger"],
        },
        {
          title: "Penarikan Simpanan",
          href: cooperativeSavingsWithdrawalsIndex().url,
          permissions: ["view_cooperative_ledger"],
        },
      ],
    },
    {
      title: "Pinjaman",
      href: "#",
      icon: CreditCard,
      items: [
        {
          title: "Data Pinjaman",
          href: cooperativeLoansIndex().url,
          permissions: ["view_cooperative_loan"],
        },
        {
          title: "Kalkulator Pinjaman",
          href: cooperativeLoansCalculator().url,
          permissions: ["view_cooperative_loan"],
        },
        {
          title: "Jenis Pinjaman",
          href: cooperativeLoanTypesIndex().url,
          permissions: ["manage_cooperative_loan_types"],
        },
      ],
    },
    {
      title: "Saldo Toko",
      href: "#",
      icon: Wallet,
      items: [
        {
          title: "Akun Saldo Toko",
          href: cooperativeStoreCreditIndex().url,
          permissions: ["view_store_credit"],
        },
        {
          title: "Verifikasi Transfer",
          href: cooperativeStoreCreditTransfersIndex().url,
          permissions: ["approve_store_credit_transfer"],
        },
        {
          title: "Laporan Saldo Toko",
          href: cooperativeStoreCreditReport().url,
          permissions: ["report_store_credit"],
        },
      ],
    },
    {
      title: "Poin & Reward",
      href: "#",
      icon: Gift,
      items: [
        {
          title: "Poin Anggota",
          href: cooperativePointsIndex().url,
          permissions: ["manage_cooperative_points"],
        },
        {
          title: "Katalog Reward",
          href: cooperativeRewardsIndex().url,
          permissions: ["manage_cooperative_rewards"],
        },
        {
          title: "Penukaran Reward",
          href: cooperativeRedemptionsIndex().url,
          permissions: ["manage_cooperative_redemption"],
        },
        {
          title: "SHU Koperasi",
          href: cooperativeShuIndex().url,
          permissions: ["manage_cooperative_shu"],
        },
      ],
    },
    {
      title: "POS Toko",
      href: "#",
      icon: Store,
      items: [
        {
          title: "Kasir POS",
          href: cooperativePosIndex().url,
          permissions: ["access_cooperative_pos"],
        },
        {
          title: "Riwayat Transaksi",
          href: cooperativePosTransactionsIndex().url,
          permissions: ["access_cooperative_pos"],
        },
        {
          title: "Pesanan Kopi",
          href: cooperativePosCoffeeOrdersIndex().url,
          permissions: ["access_cooperative_pos"],
        },
        {
          title: "Laporan Penjualan",
          href: cooperativePosReportsIndex().url,
          permissions: ["view_pos_reports"],
        },
        {
          title: "SHU POS Tahunan",
          href: cooperativePosShuIndex().url,
          permissions: ["manage_pos_shu"],
        },
      ],
    },
    {
      title: "Persediaan POS",
      href: "#",
      icon: Boxes,
      items: [
        {
          title: "Produk",
          href: cooperativePosProductsIndex().url,
          permissions: ["manage_pos_products"],
        },
        {
          title: "Kategori",
          href: cooperativePosCategoriesIndex().url,
          permissions: ["manage_pos_categories"],
        },
        {
          title: "Stok Minimum",
          href: cooperativePosProductsIndex({ query: { low_stock: 1 } }).url,
          permissions: ["manage_pos_products"],
        },
        {
          title: "Penghitungan Stok",
          href: "/cooperative/pos/inventory/counts",
          permissions: ["manage_pos_products"],
        },
        {
          title: "Penerimaan Stok",
          href: "/cooperative/pos/inventory/receipts",
          permissions: ["manage_pos_products"],
        },
        {
          title: "Transfer Stok",
          href: "/cooperative/pos/inventory/transfers",
          permissions: ["manage_pos_products"],
        },
      ],
    },
    {
      title: "Operator Koperasi",
      href: "#",
      icon: ClipboardCheck,
      permissions: ["view_cooperative_report", "manage_cooperative_settings"],
      items: [
        {
          title: "Dashboard Operator",
          href: operatorDashboard().url,
          permissions: [
            "view_cooperative_report",
            "manage_cooperative_settings",
          ],
        },
        {
          title: "Tutup Periode",
          href: operatorClosing().url,
          permissions: ["manage_cooperative_settings"],
        },
        {
          title: "Laporan Koperasi",
          href: cooperativeReportsIndex().url,
          permissions: ["view_cooperative_report"],
        },
      ],
    },
  ]),
);
const memberNavItems = computed<NavItem[]>(() => {
  if (!memberAccess.value?.can_access_financial_features) {
    return [
      {
        title: "Beranda",
        href: "/member",
        icon: LayoutGrid,
      },
      ...(memberAccess.value?.can_access_onboarding
        ? [
            {
              title: memberAccess.value.is_pending_review
                ? "Status Pengajuan"
                : "Onboarding",
              href: "/member/onboarding",
              icon: ClipboardCheck,
            } as NavItem,
          ]
        : []),
      {
        title: "Profil",
        href: "/member/profile",
        icon: UserRound,
      },
    ];
  }

  return [
    {
      title: "Beranda",
      href: "/member",
      icon: LayoutGrid,
    },
    {
      title: "Simpanan",
      href: "/member/savings",
      icon: WalletCards,
    },
    {
      title: "Saldo Toko",
      href: memberStoreAccount().url,
      icon: WalletCards,
    },
    {
      title: "Pinjaman",
      href: "/member/loans",
      icon: CreditCard,
    },
    {
      title: "Poin & Reward",
      href: "#",
      icon: Gift,
      items: [
        { title: "Poin Saya", href: "/member/points" },
        { title: "Rewards", href: "/member/rewards" },
      ],
    },
    {
      title: "Aktivitas Keuangan",
      href: "/member/transactions",
      icon: ReceiptText,
    },
    {
      title: "Profil",
      href: "/member/profile",
      icon: UserRound,
    },
  ];
});
const mainNavItems = computed(() => {
  if (isMemberOnly.value) {
    return memberNavItems.value;
  }

  if (isAdminNavigationExperience(effectiveExperience.value)) {
    return adminNavItems.value;
  }

  return filterNavByPermission(allNavItems);
});
const logoHref = computed(() => (isMemberOnly.value ? "/member" : dashboard()));
const navigationLabel = computed(() => {
  if (isMemberOnly.value) {
    return "Kojayaku";
  }

  return roleExperienceNavigationLabel(effectiveExperience.value);
});
</script>

<template>
  <Sidebar collapsible="icon" variant="inset">
    <SidebarHeader>
      <SidebarMenu>
        <SidebarMenuItem>
          <SidebarMenuButton
            size="lg"
            as-child
            class="h-14 py-1.5 group-data-[collapsible=icon]:size-8! group-data-[collapsible=icon]:p-0!"
          >
            <Link :href="logoHref" prefetch>
              <AppLogo />
            </Link>
          </SidebarMenuButton>
        </SidebarMenuItem>
      </SidebarMenu>
      <MenuSearch :items="mainNavItems" />
    </SidebarHeader>

    <SidebarContent>
      <NavMain :items="mainNavItems" :label="navigationLabel" />
    </SidebarContent>

    <SidebarFooter>
      <NavFooter :items="footerNavItems" />
      <NavUser />
      <AppVersion
        class="px-2 pb-1 text-sidebar-foreground/80! group-data-[collapsible=icon]:px-0 group-data-[collapsible=icon]:text-[9px]"
      />
    </SidebarFooter>
  </Sidebar>
  <slot />
</template>
