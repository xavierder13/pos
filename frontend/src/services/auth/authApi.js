import axios from '../../api/axiosInstance';
import { PASSIVE_HEADERS } from '../../utils/session';

// Auth — backend AuthController (`/auth`).
// - login({ email, password }) → { access_token, user, user_roles, user_permissions, session }
//     user = { id, name, email, must_change_password, password_expired, password_expires_at, has_pos_pin }
//     user.must_change_password: only the Change Password screen until a new password is set (asked by an
//       administrator, or the password had expired at this sign-in); password_expires_at: null = never.
//       Expiry is checked at sign-in only: an open session is never cut off by it.
//     session = { idle_timeout_minutes, session_lifetime_minutes, password_expiry_days } (Session Settings)
//     401 { message } wrong email / password, 403 { message } inactive account
// - init() → { user (as login), user_roles, user_permissions, session }
// - ping(passive) → { ok } — activity heartbeat; passive (X-Session-Check) = check the session only
//     401 { message } when it ended (idle / duration)
// - logout() → { message }
// - forgotPassword({ email }) → { message } (same answer whether or not the email exists)
// - resetPassword({ token, email, password, password_confirmation }) → { message }; 422 bad / expired link,
//     or 422 errors.password when a forced / expired change reuses the current password
// - updateProfile({ name, current_password?, password?, password_confirmation?, pos_pin?, pos_pin_confirmation?, clear_pos_pin? })
//     pos_pin: 4–8 digits, needs current_password, must not match another user's (manager override at the till);
//     the response's user carries has_pos_pin (the PIN itself is never returned);
//     422 errors.password when a forced / expired change reuses the current password
//     → { message, user, user_roles, user_permissions }; a new password signs out
//     the other sessions
const authApi = {
  login:         (payload) => axios.post('/auth/login', payload),
  init:          ()        => axios.get('/auth/init'),
  ping:          (passive = false) => axios.get('/auth/ping', passive ? { headers: PASSIVE_HEADERS } : undefined),
  logout:        ()        => axios.post('/auth/logout'),
  forgotPassword: (payload) => axios.post('/auth/forgot-password', payload),
  resetPassword: (payload) => axios.post('/auth/reset-password', payload),
  updateProfile: (payload) => axios.put('/auth/profile', payload),
};

export default authApi;
