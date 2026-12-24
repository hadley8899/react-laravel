import React from 'react';
import {Routes, Route, Navigate} from 'react-router-dom';
import ProtectedRoute from '../components/ProtectedRoute';

/* Public */
import Login from '../pages/Login';
import Register from '../pages/Register';
import ForgotPassword from '../pages/ForgotPassword';
import ResetPassword from '../pages/ResetPassword';
import AcceptInvitation from '../pages/AcceptInvitation';

/* Protected */
import Dashboard from '../pages/Dashboard';
import Customers from '../pages/Customers';
import Profile from '../pages/Profile';
import ApiKeys from '../pages/ApiKeys';
import Settings from '../pages/Settings';
import CustomerDetails from '../pages/CustomerDetails';
import UserManagement from '../pages/UserManagement';
import CompanySetupWizard from '../pages/CompanySetupWizard';
import Admin from '../pages/Admin';

const AppRoutes: React.FC = () => (
    <Routes>
        {/* Public */}
        <Route path="/login" element={<Login/>}/>
        <Route path="/register" element={<Register/>}/>
        <Route path="/forgot-password" element={<ForgotPassword/>}/>
        <Route path="/reset-password" element={<ResetPassword/>}/>
        <Route path="/accept-invitation" element={<AcceptInvitation/>}/>

        {/* Protected */}
        <Route element={<ProtectedRoute/>}>
            <Route path="/company-setup" element={<CompanySetupWizard/>}/>
            <Route path="/dashboard" element={<Dashboard/>}/>


            <Route path="/customers" element={<Customers/>}/>
            <Route path="/customers/:uuid" element={<CustomerDetails/>}/>





            <Route path="/profile" element={<Profile/>}/>
            <Route path="/api-keys" element={<ApiKeys/>}/>
            <Route path="/settings" element={<Settings/>}/>
            <Route path="/user-management" element={<UserManagement/>}/>
            <Route path="/admin" element={<Admin/>}/>


        </Route>

        <Route path="*" element={<Navigate to="/login" replace/>}/>
    </Routes>
);

export default AppRoutes;
