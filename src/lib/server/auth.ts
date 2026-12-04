import { cookies } from "next/headers";
import { NextResponse } from "next/server";
import { createHash, randomBytes } from "node:crypto";
import type { RowDataPacket } from "mysql2/promise";
import { exec, query } from "@/lib/server/db";
import { ROLE_TABLE, type RoleName } from "@/lib/server/accounts";

export const SESSION_COOKIE = "bioloop_session";
export type { RoleName };

export interface AuthUser {
  userId: number;
  email: string;
  fullName: string;
  role: RoleName;
}

const HOUR = 3_600_000;
export const hashToken = (token: string) => createHash("sha256").update(token).digest("hex");

function setCookie(token: string, expires?: Date) {
  cookies().set(SESSION_COOKIE, token, {
    httpOnly: true,
    sameSite: "lax",
    secure: process.env.NODE_ENV === "production" && process.env.COOKIE_SECURE !== "false",
    path: "/",
    ...(expires ? { expires } : {}), // no expiry = browser-session cookie
  });
}

/** mfaPending = password OK but the 6-digit code is still required (10 min window). */
export async function createSession(
  role: RoleName,
  accountId: number,
  remember: boolean,
  mfaPending = false
) {
  const token = randomBytes(32).toString("hex");
  const ttl = mfaPending ? 10 * 60_000 : remember ? 30 * 24 * HOUR : 12 * HOUR;
  const expires = new Date(Date.now() + ttl);
  await exec(
    "INSERT INTO sessions (token_hash, role, account_id, mfa_verified, remember, expires_at) VALUES (?, ?, ?, ?, ?, ?)",
    [hashToken(token), role, accountId, mfaPending ? 0 : 1, remember ? 1 : 0, expires]
  );
  setCookie(token, remember && !mfaPending ? expires : undefined);
}

/** Called after the MFA code is accepted: promote the pending session. */
export async function completeSession(token: string, remember: boolean) {
  const expires = new Date(Date.now() + (remember ? 30 * 24 * HOUR : 12 * HOUR));
  await exec("UPDATE sessions SET mfa_verified = 1, expires_at = ? WHERE token_hash = ?", [
    expires,
    hashToken(token),
  ]);
  setCookie(token, remember ? expires : undefined);
}

export async function destroySession() {
  const token = cookies().get(SESSION_COOKIE)?.value;
  if (token) await exec("DELETE FROM sessions WHERE token_hash = ?", [hashToken(token)]);
  cookies().delete(SESSION_COOKIE);
}

export async function getAuthUser(): Promise<AuthUser | null> {
  const token = cookies().get(SESSION_COOKIE)?.value;
  if (!token) return null;
  const sess = await query<RowDataPacket>(
    `SELECT role, account_id FROM sessions
      WHERE token_hash = ? AND mfa_verified = 1 AND expires_at > NOW() LIMIT 1`,
    [hashToken(token)]
  );
  const s = sess[0];
  if (!s || !(s.role in ROLE_TABLE)) return null;
  const { table, idCol } = ROLE_TABLE[s.role as RoleName];
  const rows = await query<RowDataPacket>(
    `SELECT ${idCol} AS account_id, email, full_name FROM ${table} WHERE ${idCol} = ? AND is_active = 1 LIMIT 1`,
    [s.account_id]
  );
  const row = rows[0];
  if (!row) return null;
  return { userId: row.account_id, email: row.email, fullName: row.full_name, role: s.role };
}

/** Use at the top of an API route: `const a = await requireUser(["admin"]); if ("response" in a) return a.response;` */
export async function requireUser(
  allowed?: RoleName[]
): Promise<{ user: AuthUser } | { response: NextResponse }> {
  const user = await getAuthUser();
  if (!user) {
    return { response: NextResponse.json({ error: "Not signed in." }, { status: 401 }) };
  }
  if (allowed && !allowed.includes(user.role)) {
    return {
      response: NextResponse.json({ error: "Your role cannot do this." }, { status: 403 }),
    };
  }
  return { user };
}
