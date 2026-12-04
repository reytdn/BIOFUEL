// Usage: npm run user:reset -- <email> <new password>
// Sets a new password for the account (any role) and closes its pending reset request.
import { randomBytes, scryptSync } from "node:crypto";
import mysql from "mysql2/promise";
import { loadEnv } from "./_env.mjs";

loadEnv();
const TABLES = {
  admin: ["admins", "admin_id"],
  operator: ["operators", "operator_id"],
  adviser: ["advisers", "adviser_id"],
  donor: ["donors", "donor_id"],
};
const [rawEmail, password] = process.argv.slice(2);
if (!rawEmail || !password) {
  console.error("Usage: npm run user:reset -- <email> <new password>");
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
  let done = false;
  for (const [role, [table, idCol]] of Object.entries(TABLES)) {
    const [rows] = await db.query(`SELECT ${idCol} AS id FROM ${table} WHERE email = ?`, [email]);
    if (!rows[0]) continue;
    await db.query(`UPDATE ${table} SET password_hash = ? WHERE ${idCol} = ?`, [hash, rows[0].id]);
    // Log the user out everywhere and close the request.
    await db.query("DELETE FROM sessions WHERE role = ? AND account_id = ?", [role, rows[0].id]);
    await db.query(
      "UPDATE password_reset_requests SET status = 'done', completed_at = UTC_TIMESTAMP() WHERE role = ? AND account_id = ? AND status = 'pending'",
      [role, rows[0].id]
    );
    console.log(`Password updated for ${role} ${email}.`);
    done = true;
  }
  if (!done) throw new Error("No account with that email.");
} catch (e) {
  console.error(e.message);
  process.exitCode = 1;
} finally {
  await db.end();
}
