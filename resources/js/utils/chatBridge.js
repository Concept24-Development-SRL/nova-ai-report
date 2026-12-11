import { ref } from 'vue'

/** Întrebarea trimisă din altă vedere (pagina unui rol) spre Chat BI: o preia primul tab nou de chat, apoi se golește. */
export const pendingPrompt = ref(null)
