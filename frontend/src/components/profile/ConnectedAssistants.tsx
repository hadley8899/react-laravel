import React, {useEffect, useState} from 'react';
import {Alert, Box, Button, CircularProgress, IconButton, InputAdornment, Stack, Tab, Tabs, TextField, Tooltip, Typography} from '@mui/material';
import ContentCopyIcon from '@mui/icons-material/ContentCopy';
import OpenInNewIcon from '@mui/icons-material/OpenInNew';
import {appName} from '../../config';
import {useNotifier} from '../../context/NotificationContext';
import {
    ConnectedAssistant,
    connectorUrl,
    disconnectAssistant,
    fetchConnectedAssistants,
} from '../../services/connectedAssistantService';

type Guide = 'claude' | 'chatgpt';

const guides: Record<Guide, {name: string; url: string; note: string; steps: React.ReactNode[]}> = {
    claude: {
        name: 'Claude',
        url: 'https://claude.ai/customize/connectors',
        note: 'Works on every Claude plan. On Team and Enterprise, an owner has to add the connector first.',
        steps: [
            <>Open Claude’s connector settings, then choose <strong>Add</strong> and <strong>Add custom connector</strong>.</>,
            <>Paste the address and select <strong>Continue</strong>. Leave the other settings as they are and select <strong>Add</strong>.</>,
            <>Select <strong>Connect</strong>, sign in to {appName} and select <strong>Allow</strong>.</>,
        ],
    },
    chatgpt: {
        name: 'ChatGPT',
        url: 'https://chatgpt.com/plugins',
        note: 'Needs ChatGPT Business, Enterprise or Edu in a web browser. An administrator may have to set it up for you.',
        steps: [
            <>Open ChatGPT’s plugins page, select the plus button, then <strong>Add custom MCP server</strong>.</>,
            <>Enter {appName} as the name, paste the address as the server URL and choose <strong>OAuth</strong>.</>,
            <>Read the warning, confirm it and select <strong>Create as a plugin</strong>.</>,
            <>Install the plugin. When asked, sign in to {appName} and select <strong>Allow</strong>.</>,
        ],
    },
};

const ConnectedAssistants: React.FC = () => {
    const {showNotification} = useNotifier();
    const [assistants, setAssistants] = useState<ConnectedAssistant[] | null>(null);
    const [guide, setGuide] = useState<Guide>('claude');
    const [loadFailed, setLoadFailed] = useState(false);
    const [disconnecting, setDisconnecting] = useState<string | null>(null);

    useEffect(() => {
        let active = true;
        fetchConnectedAssistants()
            .then(list => active && setAssistants(list))
            .catch(() => active && setLoadFailed(true));
        return () => {
            active = false;
        };
    }, []);

    const copyUrl = async () => {
        try {
            await navigator.clipboard.writeText(connectorUrl);
            showNotification('Address copied.', 'success');
        } catch {
            showNotification('Could not copy. Select the address and copy it yourself.', 'warning');
        }
    };

    const disconnect = async (assistant: ConnectedAssistant) => {
        setDisconnecting(assistant.id);
        try {
            await disconnectAssistant(assistant.id);
            setAssistants(list => (list ?? []).filter(item => item.id !== assistant.id));
            showNotification(`${assistant.name} is disconnected.`, 'success');
        } catch {
            showNotification(`Could not disconnect ${assistant.name}. Please try again.`, 'error');
        } finally {
            setDisconnecting(null);
        }
    };

    return (
        <Stack spacing={2}>
            <Typography variant="h6" component="h2">AI assistants</Typography>
            <Typography variant="body2" color="text.secondary">
                Let Claude or ChatGPT look up your customers. They see only what your role allows, and cannot change anything.
            </Typography>

            <TextField
                label="Connector address"
                value={connectorUrl}
                sx={{maxWidth: 560}}
                slotProps={{
                    input: {
                        readOnly: true,
                        endAdornment: (
                            <InputAdornment position="end">
                                <Tooltip title="Copy address">
                                    <IconButton edge="end" aria-label="Copy connector address" onClick={copyUrl}>
                                        <ContentCopyIcon fontSize="small"/>
                                    </IconButton>
                                </Tooltip>
                            </InputAdornment>
                        ),
                    },
                }}
            />

            <Box sx={{borderBottom: 1, borderColor: 'divider'}}>
                <Tabs value={guide} onChange={(_, value: Guide) => setGuide(value)} aria-label="Choose your assistant">
                    <Tab value="claude" label="Claude" id="assistant-tab-claude" aria-controls="assistant-steps"/>
                    <Tab value="chatgpt" label="ChatGPT" id="assistant-tab-chatgpt" aria-controls="assistant-steps"/>
                </Tabs>
            </Box>
            <Stack spacing={2} role="tabpanel" id="assistant-steps" aria-labelledby={`assistant-tab-${guide}`}
                   sx={{alignItems: 'flex-start'}}>
                <Typography variant="body2" color="text.secondary">{guides[guide].note}</Typography>
                <Stack component="ol" spacing={1} sx={{m: 0, pl: 3, typography: 'body2'}}>
                    <li>Copy the connector address above.</li>
                    {guides[guide].steps.map((step, index) => <li key={index}>{step}</li>)}
                </Stack>
                <Stack direction="row" spacing={2} useFlexGap sx={{alignItems: 'center', flexWrap: 'wrap'}}>
                    <Button variant="outlined" href={guides[guide].url} target="_blank" rel="noopener noreferrer"
                            endIcon={<OpenInNewIcon/>}>
                        Open {guides[guide].name}
                    </Button>
                </Stack>
            </Stack>

            <Typography variant="subtitle1" component="h3">Connected assistants</Typography>
            {loadFailed && <Alert severity="error">Could not load your connected assistants. Refresh the page to try again.</Alert>}
            {assistants === null && !loadFailed && <CircularProgress size={24}/>}
            {assistants?.length === 0 && <Typography variant="body2">No assistants are connected.</Typography>}
            {assistants?.map(assistant => (
                <Stack key={assistant.id} direction="row" spacing={2}
                       sx={{alignItems: 'center', justifyContent: 'space-between', border: 1, borderColor: 'divider', borderRadius: 1, p: 2}}>
                    <div>
                        <Typography variant="subtitle1">{assistant.name}</Typography>
                        {assistant.connected_at && (
                            <Typography variant="body2" color="text.secondary">
                                Last connected {new Date(assistant.connected_at).toLocaleString()}
                            </Typography>
                        )}
                    </div>
                    <Button color="error" disabled={disconnecting === assistant.id} onClick={() => disconnect(assistant)}>
                        Disconnect
                    </Button>
                </Stack>
            ))}
        </Stack>
    );
};

export default ConnectedAssistants;
