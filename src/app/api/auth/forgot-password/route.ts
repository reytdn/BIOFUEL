import { NextRequest, NextResponse } from "next/server";
import type { RowDataPacket } from "mysql2/promise";
import { exec, query } from "@/lib/server/db";
import { ROLE_NAMES, findAccountByEmail, type RoleName } from "@/lib/server/accounts";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

// Records a password-reset request for the admin to handle (no email server needed).
// Always answers "ok" so nobody can use this form to find out which emails have accounts.
export async function POST(req: NextRequest) {
  let body: Record<string, unknown>;
  try {
    body = await req.json();
  } catch {
    return NextResponse.json({ error: "Invalid request." }, { status: 400 });
  }
  const email = String(body.email ?? "").trim().toLowerCase();
  const role = String(body.role ?? "") as RoleName;
  if (!/^\S+@\S+\.\S+$/.test(email) || email.length > 190 || !ROLE_NAMES.includes(role)) {
    return NextResponse.json({ error: "Enter a valid email address." }, { status: 400 });
  }

  try {
    const account = await findAccountByEmail(role, email);
    if (account && account.is_active) {
      const pending = await query<RowDataPacket>(
        "SELECT request_id FROM password_reset_requests WHERE role = ? AND account_id = ? AND status = 'pending' LIMIT 1",
        [role, account.account_id]
      );
      if (!pending[0]) {
        await exec("INSERT INTO password_reset_requests (role, account_id) VALUES (?, ?)", [
          role,
          account.account_id,
        ]);
      }
    }
    return NextResponse.json({ ok: true });
  } catch (err) {
    console.error("[forgot-password]", err);
    return NextResponse.json({ error: "Could not send the request. Try again later." }, { status: 500 });
  }
}
