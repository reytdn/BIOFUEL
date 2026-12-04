// Usage: npm run user:add -- <admin|operator|adviser|donor> <email> "<Full Name>" <password>
import { randomBytes, scryptSync } from "node:crypto";
import mysql from "mysql2/promise";
import { loadEnv } from "./_env.mjs";

loadEnv();
const TABLES = { admin: "admins", operator: "operators", adviser: "advisers", donor: "donors" };
const [role, rawEmail, fullName, password] = process.argv.slice(2);
if (!TABLES[role] || !rawEmail || !fullName || !password) {
  console.error('Usage: npm run user:add -- <admin|operator|adviser|donor> <email> "<Full Name>" <password>');
  process.exit(1);
}
if (password.length < 8) {
  console.error("Password must be at least 8 characters.");
  process.exit(1);
}
const email = rawEmail.trim().toLowerCase();
const salt = randomBytes(16);
const hash = `scrypt$16384$${salt.toString("hex")}$${scryptSync(password, salt, 64, { N: 16384, r: 8, p: 1 }).toString("hex")}`;

const db = await mysql.createConnection({
  host: process.env.DB_HOST || "127.0.0.1",
  port: Number(process.env.DB_PORT || 3306),
  user: process.env.DB_USER || "root",
  password: process.env.DB_PASSWORD || "",
  database: process.env.DB_NAME || "bioloop",
});
try {
  // One email = one account type, so the login screens never clash.
  for (const [r, t] of Object.entries(TABLES)) {
    const [rows] = await db.query(`SELECT 1 FROM ${t} WHERE email = ?`, [email]);
    if (rows.length) throw new Error(`That email already exists as ${r}.`);
  }
  await db.query(`INSERT INTO ${TABLES[role]} (email, password_hash, full_name) VALUES (?, ?, ?)`, [
    email,
    hash,
    fullName,
  ]);
  console.log(`Created ${role} account ${email}.`);
} catch (e) {
  console.error(e.message);
  process.exitCode = 1;
} finally {
  await db.end();
}
