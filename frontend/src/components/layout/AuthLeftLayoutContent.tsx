import {Box, Typography, useMediaQuery, useTheme} from '@mui/material';
import CheckCircleIcon from '@mui/icons-material/CheckCircle';
import React from 'react';
import {appName} from '../../config';

/** What the sign-in and sign-up pages say about the app. Change these for each project. */
const strapline = 'Everything your business needs in one place.';
const points = [
    'Keep every customer in one list',
    'Give each person the access they need',
    'Two-factor sign-in',
    'Connect your own software and AI assistants',
];

const AuthLeftLayoutContent: React.FC = () => {
    const theme = useTheme();
    const isSmallScreen = useMediaQuery(theme.breakpoints.down('md'));

    return (
        <Box
            sx={{
                flex: 1,
                p: {xs: 3, md: 4},
                backgroundColor: 'background.paper',
                display: 'flex',
                flexDirection: 'column',
                justifyContent: 'center',
            }}
        >
            <Typography variant={isSmallScreen ? 'h5' : 'h4'} gutterBottom sx={{fontWeight: 'bold'}}>
                {appName}
            </Typography>

            <Typography variant="subtitle1" sx={{mb: 3}}>{strapline}</Typography>

            {points.map(point => (
                <Box key={point} sx={{display: 'flex', alignItems: 'center', mb: 2}}>
                    <CheckCircleIcon color="primary" sx={{mr: 1}}/>
                    <Typography variant="body1">{point}</Typography>
                </Box>
            ))}
        </Box>
    );
};

export default AuthLeftLayoutContent;
