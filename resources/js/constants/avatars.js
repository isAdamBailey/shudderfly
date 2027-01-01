// The avatars someone can pick, each the id of its character in CAST. The
// server's list is App\Support\Avatars, which a test holds to this one.
export const AVATARS = ["butt", "guster"];

/** Whether `id` is an avatar: null isn't, nor is an old generated face's id,
 * which saved notifications still carry. */
export const isAvatar = (id) => AVATARS.includes(id);
