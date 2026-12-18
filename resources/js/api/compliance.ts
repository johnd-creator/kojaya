import axios from "axios";
import reports from "@/actions/App/Http/Controllers/ComplianceReportController";

export interface ComplianceSummary {
  total_employees: number;
  compliant_employees: number;
  non_compliant_employees: number;
  certificate_compliance: {
    total: number;
    valid: number;
    expiring: number;
    expired: number;
  };
  mcu_compliance: {
    total: number;
    fit: number;
    fit_with_restriction: number;
    unfit: number;
    overdue: number;
  };
}

export interface NonCompliantEmployee {
  id: string | number;
  first_name: string;
  last_name: string | null;
  valid_certificates: number;
  next_mcu_date: string | null;
}

export async function fetchComplianceSummary(): Promise<ComplianceSummary> {
  const response = await axios.get("/api/compliance/summary");
  return response.data;
}

export async function fetchNonCompliantEmployees() {
  const response = await axios.get<{
    data: { data: NonCompliantEmployee[]; total: number };
  }>(reports.nonCompliantEmployees.url());
  return response.data.data;
}

export async function fetchCertificateCompliance() {
  const response = await axios.get<{
    summary: {
      total: number;
      valid: number;
      expiring: number;
      expired: number;
      compliance_rate: number;
    };
  }>(reports.certificateCompliance.url());
  return response.data.summary;
}

export async function fetchMcuCompliance() {
  const response = await axios.get<{
    summary: {
      total: number;
      up_to_date: number;
      due: number;
      overdue: number;
      compliance_rate: number;
    };
  }>(reports.mcuCompliance.url());
  return response.data.summary;
}
