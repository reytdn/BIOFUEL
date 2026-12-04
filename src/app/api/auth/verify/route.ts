import { NextRequest, NextResponse } from "next/server";
import { cookies } from "next/headers";
import type { RowDataPacket } from "mysql2/promise";
import { exec, query } from "@/lib/server/db";
import { SESSION_COOKIE, completeSession, hashToken } from "@/lib/server/auth";
import { verifyTotp } from "@/lib/server/totp";
import { ROLE_TABLE } from "@/lib/server/accounts";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

const MAX_ATTEMPTS = 5;

export async function POST(req: NextRequest) {
  const token = cookies().get(SESSION_COOKIE)?.value;
  if (!token) return NextResponse.json({ error: "Sign in again." }, { status: 401 });

  let code = "";
  try {
    code = String((await req.json()).code ?? "");
  } catch {}

  const rows = await query<RowDataPacket>(
    `SELECT session_id, role, account_id, remember, failed_mfa_attempts FROM sessions
      WHERE token_hash = ? AND mfa_verified = 0 AND expires_at > NOW() LIMIT 1`,
    [hashToken(token)]
  );
  const s = rows[0];
  if (!s || s.role !== "admin") return NextResponse.json({ error: "Sign in again." }, { status: 401 });

  const adm = await query<RowDataPacket>(
    "SELECT totp_secret FROM admins WHERE admin_id = ? AND totp_enabled = 1 AND is_active = 1 LIMIT 1",
    [s.account_id]
  );
  if (!adm[0]?.totp_secret) return NextResponse.json({ error: "Sign in again." }, { status: 401 });
  s.totp_secret = adm[0].totp_secret;

  if (!verifyTotp(s.totp_secret, code)) {
    if (s.failed_mfa_attempts + 1 >= MAX_ATTEMPTS) {
      await exec("DELETE FROM sessions WHERE session_id = ?", [s.session_id]);
      cookies().delete(SESSION_COOKIE);
      return NextResponse.json({ error: "Too many wrong codes. Sign in again." }, { status: 401 });
    }
    await exec("UPDATE sessions SET failed_mfa_attempts = failed_mfa_attempts + 1 WHERE session_id = ?", [
      s.session_id,
    ]);
    return NextResponse.json({ error: "That code is not correct." }, { status: 401 });
  }

  await completeSession(token, s.remember === 1);
  await exec(`UPDATE ${ROLE_TABLE.admin.table} SET last_login_at = NOW() WHERE admin_id = ?`, [s.account_id]);
  return NextResponse.json({ ok: true });
}
