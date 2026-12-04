import { NextResponse } from "next/server";
import { getAuthUser } from "@/lib/server/auth";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

export async function GET() {
  try {
    const user = await getAuthUser();
    if (!user) return NextResponse.json({ user: null }, { status: 401 });
    return NextResponse.json({
      user: { email: user.email, fullName: user.fullName, role: user.role },
    });
  } catch (err) {
    console.error("[me]", err);
    return NextResponse.json({ user: null }, { status: 500 });
  }
}
