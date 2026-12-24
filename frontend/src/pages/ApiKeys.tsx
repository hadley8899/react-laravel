import React, {useEffect, useState} from 'react';
import {
    Alert, Box, Button, Checkbox, Chip, CircularProgress, Container, Dialog, DialogActions, DialogContent, DialogTitle, FormControl, FormControlLabel,
    FormGroup, FormLabel, Link, MenuItem, Paper, Stack, TextField, Typography,
} from '@mui/material';
import VpnKeyIcon from '@mui/icons-material/VpnKey';
import {createToken, KeyAbility, listTokens, revokeToken, TokenMeta} from '../services/TokenService';
import {hasPermission} from '../services/AuthService';
import {apiErrorMessage} from '../utils/apiErrorMessage';
import MainLayout from '../components/layout/MainLayout';

const ABILITIES: Record<KeyAbility, string> = {
    'customers:read': 'Look up customers',
    'customers:write': 'Add and update customers',
};
const ALL = Object.keys(ABILITIES) as KeyAbility[];
const date = (value: string) => new Date(value).toLocaleDateString('en-GB', {day: 'numeric', month: 'short', year: 'numeric'});

const ApiKeys: React.FC = () => {
    const [keys, setKeys] = useState<TokenMeta[]>([]);
    const [docsUrl, setDocsUrl] = useState('');
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [open, setOpen] = useState(false);
    const [name, setName] = useState('');
    const [abilities, setAbilities] = useState<KeyAbility[]>(ALL);
    const [days, setDays] = useState('');
    const [saving, setSaving] = useState(false);
    const [formError, setFormError] = useState<string | null>(null);
    const [newKey, setNewKey] = useState<string | null>(null);
    const [copied, setCopied] = useState(false);
    const [deleting, setDeleting] = useState<TokenMeta | null>(null);
    const canCreate = hasPermission('create_api_tokens');

    useEffect(() => {
        listTokens().then(result => {
            setKeys(result.data);
            setDocsUrl(result.documentation_url);
        }).catch(err => setError(apiErrorMessage(err, 'Could not load your API keys.'))).finally(() => setLoading(false));
    }, []);

    const start = () => {
        setName('');
        setAbilities(ALL);
        setDays('');
        setFormError(null);
        setNewKey(null);
        setCopied(false);
        setOpen(true);
    };

    const create = async () => {
        setSaving(true);
        setFormError(null);
        try {
            const {token, meta} = await createToken({name: name.trim(), abilities, ttl_days: days ? Number(days) : undefined});
            setNewKey(token);
            setKeys(previous => [meta, ...previous]);
        } catch (err) {
            setFormError(apiErrorMessage(err, 'Could not create the key.'));
        } finally {
            setSaving(false);
        }
    };

    const remove = async () => {
        if (!deleting) return;
        setSaving(true);
        setError(null);
        try {
            await revokeToken(deleting.id);
            setKeys(previous => previous.filter(key => key.id !== deleting.id));
        } catch (err) {
            setError(apiErrorMessage(err, 'Could not delete the key.'));
        } finally {
            setSaving(false);
            setDeleting(null);
        }
    };

    return (
        <MainLayout title="API keys">
            <Container maxWidth="md" sx={{py: 4}}>
            <Paper sx={{p: {xs: 2, sm: 4}}}>
            <Typography variant="h5" component="h1" gutterBottom><VpnKeyIcon sx={{mr: 1, verticalAlign: 'middle'}}/>API keys</Typography>
            {error && <Alert severity="error" sx={{mb: 2}}>{error}</Alert>}
            <Stack direction={{xs: 'column', sm: 'row'}} sx={{justifyContent: 'space-between', alignItems: 'flex-start', gap: 2, mb: 2}}>
                <Typography color="text.secondary">
                    A key lets your other software look up and update your customers.{' '}
                    {docsUrl && <Link href={docsUrl} target="_blank" rel="noopener">Read the API documentation</Link>}
                </Typography>
                {canCreate && <Button variant="contained" onClick={start} sx={{flexShrink: 0}}>Create key</Button>}
            </Stack>

            {!canCreate && <Alert severity="info" sx={{mb: 2}}>You cannot create API keys. Ask an Admin in your business.</Alert>}
            {loading && <CircularProgress size={24}/>}
            {!loading && !error && keys.length === 0 && canCreate && <Typography color="text.secondary">You have no API keys yet.</Typography>}

            {keys.map(key => (
                <Box key={key.id} sx={{display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 2, borderTop: 1, borderColor: 'divider', py: 2}}>
                    <Box>
                        <Typography sx={{fontWeight: 600}}>{key.name}</Typography>
                        <Typography variant="body2" color="text.secondary">
                            Created {date(key.created_at)}. {key.last_used_at ? `Last used ${date(key.last_used_at)}.` : 'Never used.'}
                            {key.expires_at && ` ${new Date(key.expires_at) < new Date() ? 'Ended' : 'Ends'} ${date(key.expires_at)}.`}
                        </Typography>
                        <Stack direction="row" sx={{gap: 0.75, flexWrap: 'wrap', mt: 1}}>
                            {key.abilities.map(ability => <Chip key={ability} size="small" variant="outlined" label={ABILITIES[ability] ?? ability}/>)}
                        </Stack>
                    </Box>
                    <Button color="error" size="small" onClick={() => setDeleting(key)}>Delete</Button>
                </Box>
            ))}

            <Dialog open={open} onClose={saving || newKey ? undefined : () => setOpen(false)} fullWidth maxWidth="sm">
                <DialogTitle>{newKey ? 'Copy your key now' : 'Create an API key'}</DialogTitle>
                <DialogContent>
                    {formError && <Alert severity="error" sx={{mb: 2}}>{formError}</Alert>}
                    {newKey ? (
                        <>
                            <Typography sx={{mb: 2}}>This is the only time we show it. Keep it somewhere safe, like a password.</Typography>
                            <Stack direction="row" sx={{gap: 1}}>
                                <TextField fullWidth size="small" label="API key" value={newKey} slotProps={{input: {readOnly: true}}} onFocus={event => event.target.select()}/>
                                <Button variant="outlined" onClick={() => navigator.clipboard.writeText(newKey).then(() => setCopied(true)).catch(() => setFormError('Could not copy it. Select the key and copy it yourself.'))}>
                                    {copied ? 'Copied' : 'Copy'}
                                </Button>
                            </Stack>
                        </>
                    ) : (
                        <Stack sx={{gap: 2.5, pt: 1}}>
                            <TextField label="Name" value={name} onChange={event => setName(event.target.value)} autoFocus required
                                       helperText="What will use it, such as Website" slotProps={{htmlInput: {maxLength: 255}}}/>
                            <FormControl component="fieldset">
                                <FormLabel component="legend">What it can do</FormLabel>
                                <FormGroup>
                                    {ALL.map(ability => (
                                        <FormControlLabel key={ability} label={ABILITIES[ability]} control={
                                            <Checkbox checked={abilities.includes(ability)} onChange={event => setAbilities(previous => event.target.checked ? ALL.filter(item => item === ability || previous.includes(item)) : previous.filter(item => item !== ability))}/>
                                        }/>
                                    ))}
                                </FormGroup>
                            </FormControl>
                            <TextField select label="Stops working" value={days} onChange={event => setDays(event.target.value)}
                                       slotProps={{select: {displayEmpty: true}, inputLabel: {shrink: true}}}>
                                <MenuItem value="">Never, until I delete it</MenuItem>
                                <MenuItem value="30">After 30 days</MenuItem>
                                <MenuItem value="90">After 90 days</MenuItem>
                                <MenuItem value="365">After a year</MenuItem>
                            </TextField>
                        </Stack>
                    )}
                </DialogContent>
                <DialogActions>
                    {newKey ? <Button variant="contained" onClick={() => setOpen(false)}>Done</Button> : (
                        <>
                            <Button onClick={() => setOpen(false)} disabled={saving}>Cancel</Button>
                            <Button variant="contained" onClick={create} disabled={saving || !name.trim() || abilities.length === 0}>Create key</Button>
                        </>
                    )}
                </DialogActions>
            </Dialog>

            <Dialog open={deleting !== null} onClose={saving ? undefined : () => setDeleting(null)}>
                <DialogTitle>Delete {deleting?.name}?</DialogTitle>
                <DialogContent><Typography>Anything using this key stops working straight away.</Typography></DialogContent>
                <DialogActions>
                    <Button onClick={() => setDeleting(null)} disabled={saving}>Cancel</Button>
                    <Button color="error" onClick={remove} disabled={saving}>Delete key</Button>
                </DialogActions>
            </Dialog>
        </Paper>
            </Container>
        </MainLayout>
    );
};

export default ApiKeys;
