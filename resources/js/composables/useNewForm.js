import { onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';

/**
 * The open state of a page's "New …" dialog. The quick finder and other pages open it from outside
 * with ?new=1 (/companies?new=1); the parameter is removed at once, so a refresh does not open it again.
 */
export function useNewForm() {
    const route = useRoute();
    const router = useRouter();
    const open = ref(false);

    function openIfAsked() {
        if (!route.query.new) return;
        open.value = true;
        const { new: _, ...query } = route.query;
        router.replace({ path: route.path, query });
    }

    // Not before the page is mounted: the dialogs fill in their defaults when `open` changes from false to true.
    onMounted(openIfAsked);
    watch(() => route.query.new, openIfAsked); // asked for while already on this page

    return open;
}
