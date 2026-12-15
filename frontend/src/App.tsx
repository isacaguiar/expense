import React from 'react';
import { Routes, Route, Navigate } from 'react-router-dom';
import LoginPage from './pages/LoginPage';
import AcceptInvitePage from './pages/AcceptInvitePage';
import ForgotPasswordPage from './pages/ForgotPasswordPage';
import RegisterPage from './pages/RegisterPage';
import MyPanel from './pages/MyPanel';
import MySpending from './pages/MySpending';
import GroupForm from './pages/GroupForm';
import GroupMembersForm from './pages/GroupMembersForm';
import ExpenseManager from './pages/ExpenseManager';
import ExpenseForm from './pages/ExpenseForm';
import ExpenseView from './pages/ExpenseView';
import ExpensesEntry from './pages/ExpensesEntry';
import GroupSummary from './pages/GroupSummary';
import SummaryEntry from './pages/SummaryEntry';
import Payments from './pages/Payments';
import PaymentsEntry from './pages/PaymentsEntry';
import MembersEntry from './pages/MembersEntry';
import ReportsEntry from './pages/ReportsEntry';
import GroupReports from './pages/GroupReports';
import Profile from './pages/Profile';
import ChangePassword from './pages/ChangePassword';
import RequireAuth from './components/RequireAuth';
import GroupShellLayout from './layouts/GroupShellLayout';
import SimpleShellLayout from './layouts/SimpleShellLayout';
import ConsentBanner from './analytics/ConsentBanner';
import RouteTracker from './analytics/RouteTracker';

const App = () => {
  return (
    <>
      {/*
        Fora do `RequireAuth` e fora de qualquer layout: o consentimento
        precisa ser pedido também em `/`, `/cadastro`, `/aceitar-convite`,
        `/recuperar-senha` e `/recuperar-acesso`, que são as telas onde um
        visitante chega antes de estar autenticado.
      */}
      <ConsentBanner />

      {/* Mede cada mudança de rota; não renderiza nada. */}
      <RouteTracker />

      <Routes>
        <Route path="/" element={<LoginPage />} />
        <Route path="/aceitar-convite" element={<AcceptInvitePage />} />
        <Route path="/recuperar-senha" element={<AcceptInvitePage mode="reset" />} />
        <Route path="/recuperar-acesso" element={<ForgotPasswordPage />} />
        <Route path="/cadastro" element={<RegisterPage />} />

        {/* Rotas privadas */}
        <Route element={<RequireAuth />}>
          {/* Com grupo selecionado: sidebar/navegação de grupo (GroupShellLayout) */}
          <Route element={<GroupShellLayout />}>
            <Route path="/groups/:id/summary" element={<GroupSummary />} />
            <Route path="/groups/:id/payments" element={<Payments />} />
            <Route path="/groups/:id/expenses" element={<ExpenseManager />} />
            <Route path="/groups/:id/expenses/new" element={<ExpenseForm />} />
            <Route path="/groups/:id/expenses/:expenseId" element={<ExpenseView />} />
            <Route path="/groups/:id/members" element={<GroupMembersForm />} />
            <Route path="/groups/:id/reports" element={<GroupReports />} />
            <Route path="/groups/:id/edit" element={<GroupForm />} />
          </Route>

          {/* Sem grupo selecionado: cabeçalho simples (SimpleShellLayout) */}
          <Route element={<SimpleShellLayout />}>
            <Route path="/painel" element={<MyPanel />} />
            <Route path="/meus-gastos" element={<MySpending />} />
            {/* Rotas antigas, só redirecionam: link salvo, e-mail e favorito ainda apontam para elas. */}
            <Route path="/meus-grupos" element={<Navigate to="/painel" replace />} />
            <Route path="/dashboard" element={<Navigate to="/painel" replace />} />
            <Route path="/groups/new" element={<GroupForm />} />
            <Route path="/expenses" element={<ExpensesEntry />} />
            <Route path="/summary" element={<SummaryEntry />} />
            <Route path="/payments" element={<PaymentsEntry />} />
            <Route path="/members" element={<MembersEntry />} />
            <Route path="/reports" element={<ReportsEntry />} />
            <Route path="/profile" element={<Profile />} />
            <Route path="/change-password" element={<ChangePassword />} />
          </Route>
        </Route>

        {/* rota “catch-all” opcional */}
        <Route path="*" element={<h2>404: Página não encontrada</h2>} />
      </Routes>
    </>
  );
};

export default App;
