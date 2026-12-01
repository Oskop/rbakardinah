<script>
    window.registerUserPermissionFilter = function(tableId, tableInstance) {
        const $permissionSelect = $('#filter-permission');
        if (!$permissionSelect.length) return;

        $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
            if (!settings || !settings.nTable || settings.nTable.id !== tableId) {
                return true;
            }

            const selected = $permissionSelect.val();
            if (!selected) {
                return true;
            }

            const rowNode = settings.aoData && settings.aoData[dataIndex]
                ? settings.aoData[dataIndex].nTr
                : null;
            if (!rowNode) {
                return true;
            }

            const role = rowNode.getAttribute('data-role') || '';
            const isPic = rowNode.getAttribute('data-pic') === '1';
            const isRisk = rowNode.getAttribute('data-risk') === '1';
            const delegatedRaw = rowNode.getAttribute('data-delegated') || '';
            const delegatedList = delegatedRaw
                ? delegatedRaw.split(',').map((item) => item.trim()).filter(Boolean)
                : [];

            if (selected === 'pic') {
                return role === 'Operator' && isPic;
            }
            if (selected === 'viewer') {
                return role === 'Operator' && !isPic;
            }
            if (selected === 'risk_manage') {
                return role === 'Operator' && isRisk;
            }
            if (selected === 'pic_and_risk') {
                return role === 'Operator' && isPic && isRisk;
            }
            if (selected.startsWith('delegated:')) {
                const targetKey = selected.slice('delegated:'.length);
                return role !== 'Administrator' && delegatedList.includes(targetKey);
            }
            if (selected === 'any_special') {
                if (role === 'Operator') {
                    return isPic || isRisk || delegatedList.length > 0;
                }
                if (role === 'Supervisor') {
                    return delegatedList.length > 0;
                }
                return false;
            }
            if (selected === 'no_special') {
                return role === 'Operator' && !isPic && !isRisk && delegatedList.length === 0;
            }

            return true;
        });

        $permissionSelect.on('change', function() {
            tableInstance.draw();
        });

        const urlParams = new URLSearchParams(window.location.search);
        const presetPermission = urlParams.get('permission');
        if (presetPermission && $permissionSelect.find('option').filter((_, opt) => opt.value === presetPermission).length) {
            $permissionSelect.val(presetPermission);
            tableInstance.draw();
        }
    };
</script>
