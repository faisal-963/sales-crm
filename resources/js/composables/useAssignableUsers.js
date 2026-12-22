import { ref } from 'vue';
import { api } from '../api';

/** The people whose customers this user may see and assign, for owner filters and owner fields. */
export function useAssignableUsers() {
    const users = ref([]);
    api.get('/users/assignable')
        .then((response) => (users.value = response.data))
        .catch(() => {}); // the dropdown then only offers "All owners" or the current owner

    return users;
}
