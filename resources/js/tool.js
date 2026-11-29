import AiReport from './pages/AiReport.vue'
import InterestSphereCard from './components/InterestSphereCard.vue'

Nova.booting((app) => {
    Nova.inertia('NovaAiReport', AiReport)
    app.component('interest-sphere-card', InterestSphereCard)
})
