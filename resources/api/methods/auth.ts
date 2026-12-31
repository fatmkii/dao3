import { commonAlova } from '@/api/index';


const userLoginPoster = (binggan: string, password: string) =>
    commonAlova.Post<null>(
        '/api/login',
        {
            //第二个参数是data
            binggan: binggan,
            password: password
        },
        {
            //第三个参数是config
            name: 'userLoginPoster',
            params: {},
            localCache: null
        }
    )

export const userLogoutPoster = () => commonAlova.Post('/api/logout', {}, { localCache: null })

interface userSetPasswordParams {
    old_password: string,
    new_password: string,
}

export const logoutAll = () => commonAlova.Post('/api/logout-all', {}, { localCache: null })

const userSetPasswordPoster = (params: userSetPasswordParams) => {
    const methodInstance = commonAlova.Post<null>(
        '/api/set_password',
        params,
        {
            //第三个参数是config
            name: 'userSetPasswordPoster',
            params: {},
            localCache: null
        }
    )
    methodInstance.meta = {
        shouldRemind: true
    };
    return methodInstance
}

export { userLoginPoster, userSetPasswordParams, userSetPasswordPoster };
