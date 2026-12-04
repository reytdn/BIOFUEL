import { NextRequest, NextResponse } from "next/server";
import type { RowDataPacket } from "mysql2/promise";
import { exec, query } from "@/lib/server/db";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

const REQUESTABLE = ["operator", "adviser", "donor"]; // admin accounts are never self-requested

export async function POST(req: NextRequest) {
  let body: Record<string, unknown>;
  try {
    body = await req.json();
  } catch {
    return NextResponse.json({ error: "Invalid request." }, { status: 400 });
  }
  const role = String(body.role ?? "");
  const fullName = String(body.fullName ?? "").trim();
  const email = String(body.email ?? "").trim().toLowerCase();
  const organization = String(body.organization ?? "").trim();

  if (!REQUESTABLE.includes(role)) {
    return NextResponse.json({ error: "Access cannot be requested for this role." }, { status: 400 });
  }
  if (fullName.length < 2 || fullName.length > 120) {
    return NextResponse.json({ error: "Enter your full name." }, { status: 400 });
  }
  if (!/^\S+@\S+\.\S+$/.test(email) || email.length > 190) {
    return NextResponse.json({ error: "Enter a valid email address." }, { status: 400 });
  }
  if (organization.length > 150) {
    return NextResponse.json({ error: "Organization name is too long." }, { status: 400 });
  }

  try {
    // Same person asking twice = one pending request.
    const pending = await query<RowDataPacket>(
      "SELECT request_id FROM access_requests WHERE role = ? AND email = ? AND status = 'pending' LIMIT 1",
      [role, email]
    );
    if (!pending[0]) {
      await exec(
        "INSERT INTO access_requests (role, full_name, email, organization) VALUES (?, ?, ?, ?)",
        [role, fullName, email, organization || null]
      );
    }
    return NextResponse.json({ ok: true });
  } catch (err) {
    console.error("[request-access]", err);
    return NextResponse.json({ error: "Could not send the request. Try again later." }, { status: 500 });
  }
}
