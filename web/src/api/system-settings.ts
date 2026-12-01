import axios from 'axios';

export interface UserSetting {
  default_avatar: string;
  default_avatar_url?: string;
}

export interface LoginSetting {
  login_way: number[];
  coerce_mobile: number;
  login_agreement: number;
  third_auth: number;
  wechat_auth: number;
}

export const getUserSetting = () =>
  axios.get<UserSetting>('/adminapi/v1/config/config/get-user');
export const saveUserSetting = (data: UserSetting) =>
  axios.post('/adminapi/v1/config/config/save-user', {
    default_avatar: data.default_avatar,
  });
export const getLoginSetting = () =>
  axios.get<LoginSetting>('/adminapi/v1/config/config/get-login');
export const saveLoginSetting = (data: LoginSetting) =>
  axios.post('/adminapi/v1/config/config/save-login', data);
