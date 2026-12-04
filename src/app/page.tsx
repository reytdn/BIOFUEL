"use client";

import React, { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { LogOut } from "lucide-react";
import { AuthGate } from "@/components/auth/AuthGate";
import { getSessionUser, signOut, type SessionUser } from "@/lib/auth";

// Blank page shown after login. The old dashboard was removed; build the new one here.
export default function Home() {
  const router = useRouter();
  const [user, setUser] = useState<SessionUser | null>(null);

  useEffect(() => {
    getSessionUser().then(setUser);
  }, []);

  const handleLogout = async () => {
    await signOut();
    router.replace("/login");
  };

  return (
    <AuthGate>
      <header className="w-full bg-white border-b border-[#e5e9e6] px-6 py-3.5 flex items-center justify-between">
        <span className="text-lg font-bold text-[#194a32]">BioLoop</span>
        <div className="flex items-center gap-3">
          <span className="text-sm text-gray-600">{user?.fullName}</span>
          <button
            onClick={handleLogout}
            className="flex items-center gap-1.5 text-sm text-gray-600 hover:text-[#194a32]"
          >
            <LogOut size={16} /> Log out
          </button>
        </div>
      </header>
      <main className="p-6" />
    </AuthGate>
  );
}
