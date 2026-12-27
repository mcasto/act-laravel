// No look-alikes (0/O, 1/l/I), in case one ever has to be read out or typed.
const CHARACTERS =
  "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%*-_=+?";

/**
 * Random password from the browser's cryptographic generator.
 */
export default (length = 20) => {
  // Bytes past the last full multiple are skipped so that every character is
  // equally likely.
  const limit = 256 - (256 % CHARACTERS.length);
  let password = "";

  while (password.length < length) {
    const [byte] = crypto.getRandomValues(new Uint8Array(1));
    if (byte < limit) password += CHARACTERS[byte % CHARACTERS.length];
  }

  return password;
};
