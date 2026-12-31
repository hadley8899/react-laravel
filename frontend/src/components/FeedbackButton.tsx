import {useState} from 'react';
import {ListItemButton, ListItemIcon, ListItemText} from '@mui/material';
import FeedbackOutlined from '@mui/icons-material/FeedbackOutlined';
import {FeedbackDialog} from './FeedbackDialog';

export function FeedbackButton() {
    const [open, setOpen] = useState(false);

    return (
        <>
            <ListItemButton onClick={() => setOpen(true)}>
                <ListItemIcon><FeedbackOutlined/></ListItemIcon>
                <ListItemText primary="Send feedback"/>
            </ListItemButton>
            {open && <FeedbackDialog onClose={() => setOpen(false)}/>}
        </>
    );
}
