"use client";

import React, { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { hasSession } from "@/lib/auth";

/** Renders children only when signed in; otherwise sends the visitor to /login. */
export function AuthGate({ children }: { children: React.ReactNode }) {
  const router = useRouter();
  const [ok, setOk] = useState(false);

  useEffect(() => {
    let active = true;
    hasSession().then((signedIn) => {
      if (!active) return;
      if (signedIn) setOk(true);
      else router.replace("/login");
    });
    return () => {
      active = false;
    };
  }, [router]);

  if (!ok) return <div className="min-h-screen bg-[#f4f6f5]" />;
  return <>{children}</>;
}
