import React, { useEffect, useState } from 'react';
import { Autocomplete, CircularProgress, TextField } from '@mui/material';
import { Tag } from '../../interfaces/Tag';
import { getTags } from '../../services/TagService';
import TagChip from '../TagChip';

interface TagFilterSelectProps {
    value: Tag[];
    onChange: (tags: Tag[]) => void;
    disabled?: boolean;
    sx?: object; // Added sx prop
}

const TagFilterSelect: React.FC<TagFilterSelectProps> = ({
                                                             value,
                                                             onChange,
                                                             disabled = false,
                                                             sx = {}, // Default to empty object
                                                         }) => {
    const [options, setOptions] = useState<Tag[]>([]);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        setLoading(true);
        getTags()
            .then(setOptions)
            .finally(() => setLoading(false));
    }, []);

    return (
        <Autocomplete
            multiple
            size="small"
            options={options}
            value={value}
            disableCloseOnSelect
            getOptionLabel={(o) => o.name}
            isOptionEqualToValue={(a, b) => a.uuid === b.uuid}
            onChange={(_e, v) => onChange(v)}
            filterSelectedOptions
            loading={loading}
            disabled={disabled}
            sx={{minWidth: 220, ...sx}} // Merge default and passed sx
            renderInput={(params) => (
                <TextField
                    {...params}
                    label="Filter by tags"
                    placeholder="Select tag"
                    slotProps={{
                        ...params.slotProps,

                        input: {
                            ...params.slotProps.input,
                            endAdornment: (
                                <>
                                    {loading && <CircularProgress size={18} />}
                                    {params.slotProps.input.endAdornment}
                                </>
                            ),
                        }
                    }}
                />
            )}
            renderValue={(selected, getItemProps) =>
                selected.map((tag, idx) => (
                    <TagChip tag={tag} {...getItemProps({ index: idx })} />
                ))
            }
        />
    );
};

export default TagFilterSelect;
