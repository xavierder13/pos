import axios from '../../api/axiosInstance';

// Session Settings — backend SessionSettingController (session-setting-edit).
// Stored in the database: changing them needs no code change and applies to
// every session at once.
// - get() → { data: { idle_timeout_minutes, session_lifetime_minutes, password_expiry_days },
//          limits: { idle_min, idle_max, lifetime_min, lifetime_max, password_days_min, password_days_max } }
// - update({ idle_timeout_minutes, session_lifetime_minutes, password_expiry_days }) → { message, data, limits }; 422 field errors
//   password_expiry_days = the default password lifetime for users without their own (a user may also never expire)
const sessionSettingApi = {
  get:    ()        => axios.get('/session-settings'),
  update: (payload) => axios.put('/session-settings', payload),
};

export default sessionSettingApi;
