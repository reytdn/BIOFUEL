import { NextRequest, NextResponse } from "next/server";
import { exec } from "@/lib/server/db";
import { DUMMY_HASH, verifyPassword } from "@/lib/server/password";
import { createSession } from "@/lib/server/auth";
import { ROLE_NAMES, ROLE_TABLE, findAccountByEmail, type RoleName } from "@/lib/server/accounts";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

export async function POST(req: NextRequest) {
  let body: Record<string, unknown>;
  try {
    body = await req.json();
  } catch {
    return NextResponse.json({ error: "Invalid request." }, { status: 400 });
  }
  const email = String(body.email ?? "").trim().toLowerCase();
  const password = String(body.password ?? "");
  const role = String(body.role ?? "") as RoleName;
  const remember = body.remember === true;

  if (!email || !password) {
    return NextResponse.json({ error: "Enter your email and password." }, { status: 400 });
  }
  if (!ROLE_NAMES.includes(role)) {
    return NextResponse.json({ error: "Unknown login type." }, { status: 400 });
  }

  try {
    // Look in the table for the role of this login screen.
    const account = await findAccountByEmail(role, email);
    const ok = await verifyPassword(password, account?.password_hash ?? DUMMY_HASH);

    if (!account || !ok || !account.is_active) {
      // Maybe the right password but the wrong login screen? Check the other tables.
      if (!account) {
        for (const other of ROLE_NAMES.filter((r) => r !== role)) {
          const a = await findAccountByEmail(other, email);
          if (a && a.is_active && (await verifyPassword(password, a.password_hash))) {
            return NextResponse.json({ error: "wrong_role" }, { status: 403 });
          }
        }
      }
      return NextResponse.json({ error: "Invalid email or password." }, { status: 401 });
    }

    await exec("DELETE FROM sessions WHERE role = ? AND account_id = ? AND expires_at < NOW()", [
      role,
      account.account_id,
    ]);

    if (account.totp_enabled === 1 && account.totp_secret) {
      await createSession(role, account.account_id, remember, true);
      return NextResponse.json({ mfaRequired: true });
    }
    await createSession(role, account.account_id, remember);
    const { table, idCol } = ROLE_TABLE[role];
    await exec(`UPDATE ${table} SET last_login_at = NOW() WHERE ${idCol} = ?`, [account.account_id]);
    return NextResponse.json({ ok: true });
  } catch (err) {
    console.error("[login]", err);
    return NextResponse.json(
      { error: "Cannot reach the database. Check your DB_* settings in .env.local." },
      { status: 500 }
    );
  }
}
