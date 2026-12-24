import React, {createContext, useState, useEffect, ReactNode, useContext} from 'react';
import {getAuthUser, logout as logoutService} from '../services/AuthService.ts';
import {SESSION_EXPIRED_EVENT} from '../services/api.ts';
import User from '../interfaces/User';

interface AuthContextType {
    user: User | null;
    loading: boolean;
    /** True when the user was signed out because the API rejected their session. */
    sessionExpired: boolean;
    setUser: (user: User | null) => void;
    logout: () => void;
}

export const AuthContext = createContext<AuthContextType>({
    user: null,
    loading: true,
    sessionExpired: false,
    setUser: () => {
    },
    logout: () => {
    },
});

export const useAuth = () => useContext(AuthContext);

export const AuthProvider: React.FC<{ children: ReactNode }> = ({children}) => {
    const [user, setUserState] = useState<User | null>(null);
    const [loading, setLoading] = useState(true);
    const [sessionExpired, setSessionExpired] = useState(false);

    const setUser = (next: User | null) => {
        if (next) {
            setSessionExpired(false);
            // Permission checks read this copy, so keep it in step with the latest profile
            localStorage.setItem('user', JSON.stringify(next));
        }
        setUserState(next);
    };

    useEffect(() => {
        const onExpired = () => {
            setSessionExpired(true);
            setUserState(null);
        };
        window.addEventListener(SESSION_EXPIRED_EVENT, onExpired);
        return () => window.removeEventListener(SESSION_EXPIRED_EVENT, onExpired);
    }, []);

    useEffect(() => {
        // Check if user is logged in on page load
        const checkAuth = async () => {
            try {
                const userData = await getAuthUser();
                setUser(userData);
            } catch {
                setUser(null);
            } finally {
                setLoading(false);
            }
        };

        checkAuth().then(() => {
        });
    }, []);

    const logout = () => {
        logoutService().then(() => {
            setUser(null);
            localStorage.removeItem("user");
            localStorage.removeItem("token");
        }).catch(error => {
            console.error('Logout error:', error);
            // Still clear user on error
            setUser(null);
        });
    };

    return (
        <AuthContext.Provider value={{user, loading, sessionExpired, setUser, logout}}>
            {children}
        </AuthContext.Provider>
    );
};