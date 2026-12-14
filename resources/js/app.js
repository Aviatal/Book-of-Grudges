import './bootstrap';
import './sidebar-hash-nav';

import { createApp } from 'vue';
import {createVuetify} from "vuetify";
import VueKonva from 'vue-konva';
import CharacterSheet from "./vue/views/character-sheet/CharacterSheet.vue";
import Tabletop from "./vue/views/session/Tabletop.vue";
import WeaponsIndex from "./vue/views/weapons/WeaponsIndex.vue";
// Import nazwany, nie domyślny: paczka wystawia tylko UMD, a Vite 8 przy imporcie domyślnym
// zwraca cały module.exports zamiast pluginu — `this.$toast` byłby wtedy undefined.
import {ToastPlugin} from 'vue-toast-notification';
import 'vue-toast-notification/dist/theme-bootstrap.css';
import VueSelect  from "vue-select";
import {
    VTextField, VBtn, VCol, VRow, VDataTable, VDialog, VCard, VCardText, VCardTitle, VCardActions, VProgressCircular,
    VAutocomplete, VRating, VListItem, VListItemSubtitle, VForm, VIcon, VTooltip
} from 'vuetify/components';
import ArmorsIndex from "./vue/views/armors/ArmorsIndex.vue";
import SkillsIndex from "./vue/views/skills/SkillsIndex.vue";
import SpellsIndex from "./vue/views/spells/SpellsIndex.vue";
import TalentsIndex from "./vue/views/talents/TalentsIndex.vue";
import CurrencyConverter from "./vue/components/CurrencyConverter.vue";
import CollapsibleSection from "./vue/components/CollapsibleSection.vue";
import FooterText from "./vue/components/FooterText.vue";
import ExperienceManagement from "./vue/views/panel/experience/ExperienceManagement.vue";
import Purchases from "./vue/views/panel/purchases/Purchases.vue";
import SpendFortunePoint from "./vue/components/SpendFortunePoint.vue";
import SpendFatePoint from "./vue/components/SpendFatePoint.vue";
import FortunePointsManagement from "@/views/panel/fortune-points/FortunePointsManagement.vue";
import TokensManagement from "@/views/panel/tokens/TokensManagement.vue";
import TokenCreate from "@/views/panel/tokens/TokenCreate.vue";
import TokenEdit from "@/views/panel/tokens/TokenEdit.vue";
import CampaignManagement from "@/views/panel/campaign/CampaignManagement.vue";
import Statistics from "@/views/statistics/Statistics.vue";
import Swal from 'sweetalert2'
import CreateHeroView from "@/views/hero-creating/CreateHeroView.vue";
import '@mdi/font/css/materialdesignicons.css'
import { aliases, mdi } from 'vuetify/iconsets/mdi'

const vuetify = createVuetify({
    components: {
        VTextField, VBtn, VCol, VRow, VDataTable, VDialog, VCard, VCardText, VCardTitle, VCardActions, VProgressCircular,
        VAutocomplete, VRating, VListItem, VListItemSubtitle, VForm, VIcon, VTooltip
    },
    theme: {
        defaultTheme: 'dark',
        themes: {
            dark: {
                dark: true,
                colors: {
                    primary: '#d4af37',
                    'primary-darken-1': '#8b5a2b',
                    secondary: '#6b4a24',
                    surface: '#191510',
                    'surface-variant': '#221d16',
                    background: '#100e0b',
                    error: '#a8341f',
                    'on-surface': '#e8dcc0',
                    'on-background': '#e8dcc0',
                    'on-primary': '#100e0b',
                }
            }
        }
    },
    icons: {
        defaultSet: 'mdi',
        aliases,
        sets: {
            mdi,
        },
    },
});

window.axios.defaults.baseURL = document.head
    .querySelector('meta[name="base-url"]')
    .content;

const customSwal = Swal.mixin({
    background: "#181818",
    color: "#d4af37",
    confirmButtonColor: "#FFA500",
    denyButtonColor: "#444",
});
window.customSwal = customSwal;

const app = createApp({
        data() {
            return {
                mobileMenuOpen: false,
            };
        },
        watch: {
            mobileMenuOpen(isOpen) {
                document.body.style.overflow = isOpen ? 'hidden' : '';
            },
        },
    })
    .use(vuetify)
    .use(ToastPlugin)
    .use(VueKonva);

app.config.globalProperties.$calculatePrice = (price) => {
    let priceInGold = price / 240;
    if (price < 1) {
        let priceInSilver = price / 12
        if (priceInSilver < 1) {
            if (price) {
                return price + ' p'
            } else {
                return '-'
            }
        }
        return priceInSilver + ' s'
    }
    return priceInGold + ' zk'
};

app.component('v-select', VueSelect);

//FRONT
app.component('create-hero-view', CreateHeroView)
app.component('character-sheet', CharacterSheet);
app.component('tabletop', Tabletop);
app.component('weapons-index', WeaponsIndex);
app.component('armors-index', ArmorsIndex);
app.component('skills-index', SkillsIndex);
app.component('spells-index', SpellsIndex);
app.component('talents-index', TalentsIndex);
app.component('currency-converter', CurrencyConverter);
app.component('collapsible-section', CollapsibleSection);
app.component('spend-fortune-point', SpendFortunePoint);
app.component('spend-fate-point', SpendFatePoint);
app.component('footer-text', FooterText);
app.component('statistics-page', Statistics);

//PANEL
app.component('experience-management', ExperienceManagement)
app.component('fortune-points-management', FortunePointsManagement)
app.component('purchases', Purchases)
app.component('tokens-management', TokensManagement)
app.component('token-create', TokenCreate)
app.component('token-edit', TokenEdit)
app.component('campaign-management', CampaignManagement)

app.mount('#app');
