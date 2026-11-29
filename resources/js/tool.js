import AiReport from './pages/AiReport.vue'
import InterestSphereCard from './components/InterestSphereCard.vue'
import CustomerProfileCard from './components/CustomerProfileCard.vue'

Nova.booting((app) => {
    Nova.inertia('NovaAiReport', AiReport)
    app.component('interest-sphere-card', InterestSphereCard)
    app.component('customer-profile-card', CustomerProfileCard)
})
