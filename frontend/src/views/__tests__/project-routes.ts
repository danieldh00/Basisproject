import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import ProjectPanel from '@/components/projects/ProjectPanel.vue'

import ProjectsView from '../ProjectsView.vue'
import ProjectView from '../ProjectView.vue'

/** The project routes as in the real router (ADR 0036), without the auth guard, for view tests. */
export function projectRouter(): Router {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/tags', name: 'tags', component: { template: '<p>tags</p>' } },
      {
        path: '/projecten',
        name: 'projects',
        component: ProjectsView,
        children: [{ path: 'nieuw', name: 'project-new', component: ProjectPanel }],
      },
      {
        path: '/projecten/:id',
        name: 'project',
        component: ProjectView,
        props: true,
        children: [
          { path: 'bewerken', name: 'project-edit', component: ProjectPanel, props: true },
          { path: 'melding/:reportId', name: 'project-report', component: { template: '<aside>melding</aside>' } },
        ],
      },
    ],
  })
}
