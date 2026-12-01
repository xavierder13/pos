// src/hooks/useModifierGroupOptions.js — active modifier groups as Select options ({ value: id, label: name }).

import { useEffect, useState } from 'react';
import modifierGroupApi from '../services/modifier_groups/modifierGroupApi';

const useModifierGroupOptions = () => {
  const [options, setOptions] = useState([]);

  useEffect(() => {
    let alive = true;
    modifierGroupApi.getAll({ active: 1, per_page: 100, sort: 'name', order: 'asc' })
      .then(({ data }) => alive && setOptions(data.data.map((g) => ({ value: g.id, label: g.name }))))
      .catch(() => {});
    return () => { alive = false; };
  }, []);

  return options;
};

export default useModifierGroupOptions;
