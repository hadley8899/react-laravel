import {useState} from 'react';
import {Alert, Button, Dialog, DialogActions, DialogContent, DialogTitle, MenuItem, Stack, TextField, Typography} from '@mui/material';
import {sendFeedback, type FeedbackKind} from '../services/feedbackService';

const kinds: Record<FeedbackKind, string> = {problem: 'Something is not working', idea: 'An idea', other: 'Something else'};

export function FeedbackDialog({onClose}: {onClose: () => void}) {
    const [kind, setKind] = useState<FeedbackKind>('problem');
    const [message, setMessage] = useState('');
    const [state, setState] = useState<'writing' | 'sending' | 'sent'>('writing');
    const [failed, setFailed] = useState(false);

    const send = async () => {
        setState('sending');
        setFailed(false);
        try {
            await sendFeedback(kind, message.trim());
            setState('sent');
        } catch {
            setFailed(true);
            setState('writing');
        }
    };

    return (
        <Dialog
            open
            fullWidth
            maxWidth="sm"
            aria-labelledby="feedback-title"
            onClose={(_, reason) => {
                if (reason === 'escapeKeyDown' || !message.trim() || state === 'sent') onClose();
            }}
        >
            <DialogTitle id="feedback-title">Send feedback</DialogTitle>
            <DialogContent>
                {state === 'sent' ? (
                    <Alert severity="success">Thank you. We have got your message.</Alert>
                ) : (
                    <Stack spacing={2} sx={{pt: 1}}>
                        {failed && <Alert severity="error">We could not send that. Your message is still here, so please try again in a while.</Alert>}
                        <TextField select label="What is it about?" value={kind} onChange={(event) => setKind(event.target.value as FeedbackKind)}>
                            {Object.entries(kinds).map(([value, label]) => <MenuItem key={value} value={value}>{label}</MenuItem>)}
                        </TextField>
                        <TextField
                            label={kind === 'problem' ? 'What happened, and what did you expect?' : 'Your message'}
                            value={message}
                            onChange={(event) => setMessage(event.target.value)}
                            multiline
                            minRows={5}
                            autoFocus
                            required
                            slotProps={{htmlInput: {maxLength: 5000}}}
                        />
                        <Typography variant="body2" color="textSecondary">
                            We also get your name, email address, the page you are on and your browser type.
                        </Typography>
                    </Stack>
                )}
            </DialogContent>
            <DialogActions>
                <Button onClick={onClose}>{state === 'sent' ? 'Close' : 'Cancel'}</Button>
                {state !== 'sent' && (
                    <Button variant="contained" onClick={send} disabled={!message.trim() || state === 'sending'}>
                        {state === 'sending' ? 'Sending…' : 'Send'}
                    </Button>
                )}
            </DialogActions>
        </Dialog>
    );
}
