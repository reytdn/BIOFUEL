import { randomBytes, scrypt, timingSafeEqual } from "node:crypto";

const KEY_LEN = 64;
const COST = 16384; // scrypt N
// A well-formed hash that never matches; used so unknown emails take the same time as wrong passwords.
export const DUMMY_HASH = `scrypt$${COST}$${"00".repeat(16)}$${"00".repeat(KEY_LEN)}`;

function derive(password: string, salt: Buffer, n: number): Promise<Buffer> {
  return new Promise((resolve, reject) => {
    scrypt(password, salt, KEY_LEN, { N: n, r: 8, p: 1 }, (err, key) =>
      err ? reject(err) : resolve(key)
    );
  });
}

/** Returns "scrypt$N$saltHex$hashHex" - this is what goes in the password_hash column. */
export async function hashPassword(password: string): Promise<string> {
  const salt = randomBytes(16);
  const key = await derive(password, salt, COST);
  return `scrypt$${COST}$${salt.toString("hex")}$${key.toString("hex")}`;
}

export async function verifyPassword(password: string, stored: string): Promise<boolean> {
  const parts = stored.split("$");
  if (parts.length !== 4 || parts[0] !== "scrypt") return false;
  const n = Number(parts[1]);
  if (!Number.isInteger(n) || n < 2) return false;
  const salt = Buffer.from(parts[2], "hex");
  const expected = Buffer.from(parts[3], "hex");
  if (expected.length !== KEY_LEN) return false;
  const actual = await derive(password, salt, n);
  return timingSafeEqual(actual, expected);
}
