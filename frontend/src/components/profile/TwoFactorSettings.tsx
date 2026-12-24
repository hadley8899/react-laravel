import React, {useEffect, useState} from 'react';
import {Alert, Box, Button, Chip, CircularProgress, Stack, TextField, Typography} from '@mui/material';
import {isAxiosError} from 'axios';
import {useNotifier} from '../../context/NotificationContext';
import {
    beginTwoFactorSetup,
    confirmTwoFactorSetup,
    disableTwoFactor,
    fetchTwoFactorStatus,
    regenerateRecoveryCodes,
    TwoFactorSetup,
} from '../../services/twoFactorService';

type Action = 'setup' | 'confirm' | 'disable' | 'regenerate';

const submitLabels: Record<Action, string> = {
    setup: 'Continue',
    confirm: 'Turn on',
    disable: 'Turn off',
    regenerate: 'Replace codes',
};

type TwoFactorSettingsProps = {
    /** Turning two-factor on or off signs the person out elsewhere and disconnects AI assistants. */
    onSessionsEnded: () => void;
};

const TwoFactorSettings: React.FC<TwoFactorSettingsProps> = ({onSessionsEnded}) => {
    const {showNotification} = useNotifier();
    const [enabled, setEnabled] = useState<boolean | null>(null);
    const [loadFailed, setLoadFailed] = useState(false);
    const [action, setAction] = useState<Action | null>(null);
    const [setup, setSetup] = useState<TwoFactorSetup | null>(null);
    const [recoveryCodes, setRecoveryCodes] = useState<string[] | null>(null);
    const [password, setPassword] = useState('');
    const [code, setCode] = useState('');
    const [errors, setErrors] = useState<{current_password?: string; code?: string; general?: string}>({});
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        let active = true;
        fetchTwoFactorStatus()
            .then(status => active && setEnabled(status))
            .catch(() => active && setLoadFailed(true));
        return () => {
            active = false;
        };
    }, []);

    const start = (next: Action | null) => {
        setAction(next);
        setSetup(null);
        setPassword('');
        setCode('');
        setErrors({});
    };

    const submit = async (event: React.FormEvent) => {
        event.preventDefault();
        setSaving(true);
        setErrors({});
        const credentials = {current_password: password, code: code.trim()};
        try {
            if (action === 'setup') {
                setSetup(await beginTwoFactorSetup(password));
                setAction('confirm');
                return;
            }
            if (action === 'confirm') {
                setRecoveryCodes(await confirmTwoFactorSetup(credentials));
                setEnabled(true);
                onSessionsEnded();
            } else if (action === 'regenerate') {
                setRecoveryCodes(await regenerateRecoveryCodes(credentials));
            } else {
                await disableTwoFactor(credentials);
                setEnabled(false);
                onSessionsEnded();
                showNotification('Two-factor authentication is off.', 'success');
            }
            start(null);
        } catch (error) {
            const data = isAxiosError(error) ? error.response?.data : undefined;
            const fields = data?.errors as Record<string, string[]> | undefined;
            setErrors(fields?.current_password || fields?.code
                ? {current_password: fields.current_password?.[0], code: fields.code?.[0]}
                : {general: data?.message ?? 'Something went wrong. Please try again.'});
        } finally {
            setSaving(false);
        }
    };

    const copyCodes = async () => {
        try {
            await navigator.clipboard.writeText((recoveryCodes ?? []).join('\n'));
            showNotification('Recovery codes copied.', 'success');
        } catch {
            showNotification('Could not copy. Select the codes and copy them yourself.', 'warning');
        }
    };

    return (
        <Stack spacing={2}>
            <Stack direction="row" spacing={1.5} sx={{alignItems: 'center'}}>
                <Typography variant="h6" component="h2">Two-factor authentication</Typography>
                {enabled !== null && <Chip size="small" color={enabled ? 'success' : 'default'} label={enabled ? 'On' : 'Off'}/>}
            </Stack>
            <Typography variant="body2" color="text.secondary">
                Ask for a code from an authenticator app, as well as your password, when you sign in.
            </Typography>

            {loadFailed && <Alert severity="error">Could not load your two-factor settings. Refresh the page to try again.</Alert>}
            {enabled === null && !loadFailed && <CircularProgress size={24}/>}

            {enabled !== null && !action && !recoveryCodes && (
                <Stack direction={{xs: 'column', sm: 'row'}} spacing={1}>
                    {enabled ? (
                        <>
                            <Button variant="outlined" onClick={() => start('regenerate')}>Replace recovery codes</Button>
                            <Button color="error" onClick={() => start('disable')}>Turn off</Button>
                        </>
                    ) : (
                        <Button variant="outlined" onClick={() => start('setup')}>Set up authenticator app</Button>
                    )}
                </Stack>
            )}

            {action && (
                <Stack component="form" spacing={2} onSubmit={submit} sx={{maxWidth: 480}}>
                    {errors.general && <Alert severity="error">{errors.general}</Alert>}
                    {action === 'confirm' && setup && (
                        <>
                            <Typography variant="body2">
                                Scan this with your authenticator app, or type in the setup key. Then enter the six-digit code it shows.
                            </Typography>
                            <Box component="img" src={setup.qr_code} alt="Authenticator setup QR code"
                                 sx={{width: 200, height: 200, bgcolor: 'common.white', alignSelf: 'flex-start'}}/>
                            <TextField label="Setup key" value={setup.secret} slotProps={{input: {readOnly: true}}}/>
                        </>
                    )}
                    {action === 'disable' && (
                        <Alert severity="warning">You will sign in with just your password, and your recovery codes will stop working.</Alert>
                    )}
                    {action === 'regenerate' && <Alert severity="info">Your old recovery codes will stop working.</Alert>}
                    {action !== 'confirm' && (
                        <TextField
                            label="Current password"
                            type="password"
                            autoComplete="current-password"
                            required
                            autoFocus
                            value={password}
                            onChange={event => setPassword(event.target.value)}
                            error={Boolean(errors.current_password)}
                            helperText={errors.current_password}
                        />
                    )}
                    {action !== 'setup' && (
                        <TextField
                            label={action === 'confirm' ? 'Six-digit code' : 'Authenticator or recovery code'}
                            autoComplete="one-time-code"
                            required
                            value={code}
                            onChange={event => setCode(event.target.value)}
                            error={Boolean(errors.code)}
                            helperText={errors.code}
                        />
                    )}
                    <Stack direction="row" spacing={1}>
                        <Button type="submit" variant="contained" color={action === 'disable' ? 'error' : 'primary'} disabled={saving}>
                            {submitLabels[action]}
                        </Button>
                        <Button disabled={saving} onClick={() => start(null)}>Cancel</Button>
                    </Stack>
                </Stack>
            )}

            {recoveryCodes && (
                <>
                    <Alert severity="success">
                        Save these recovery codes somewhere safe. Each one works once if you lose your authenticator app. They are only shown now.
                    </Alert>
                    <Box sx={{display: 'grid', gap: 1, gridTemplateColumns: {xs: '1fr', md: '1fr 1fr'}}}>
                        {recoveryCodes.map(value => (
                            <Typography key={value} component="code" variant="body2"
                                        sx={{fontFamily: 'monospace', overflowWrap: 'anywhere', bgcolor: 'action.hover', p: 1}}>
                                {value}
                            </Typography>
                        ))}
                    </Box>
                    <Stack direction="row" spacing={1}>
                        <Button variant="outlined" onClick={copyCodes}>Copy codes</Button>
                        <Button onClick={() => setRecoveryCodes(null)}>I’ve saved them</Button>
                    </Stack>
                </>
            )}
        </Stack>
    );
};

export default TwoFactorSettings;
