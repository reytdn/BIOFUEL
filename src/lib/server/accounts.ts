import type { RowDataPacket } from "mysql2/promise";
import { query } from "@/lib/server/db";

export type RoleName = "admin" | "operator" | "adviser" | "donor";
export const ROLE_NAMES: RoleName[] = ["admin", "operator", "adviser", "donor"];

// Fixed whitelist - these strings are the only ones ever put into SQL.
export const ROLE_TABLE: Record<RoleName, { table: string; idCol: string }> = {
  admin: { table: "admins", idCol: "admin_id" },
  operator: { table: "operators", idCol: "operator_id" },
  adviser: { table: "advisers", idCol: "adviser_id" },
  donor: { table: "donors", idCol: "donor_id" },
};

export async function findAccountByEmail(role: RoleName, email: string) {
  const { table, idCol } = ROLE_TABLE[role];
  const extra = role === "admin" ? ", totp_secret, totp_enabled" : ", NULL AS totp_secret, 0 AS totp_enabled";
  const rows = await query<RowDataPacket>(
    `SELECT ${idCol} AS account_id, email, password_hash, full_name, is_active${extra}
       FROM ${table} WHERE email = ? LIMIT 1`,
    [email]
  );
  return rows[0] ?? null;
}
