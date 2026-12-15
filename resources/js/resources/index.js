import {
  equipmentResource, testObjectResource, sampleResource,
  waterOrderResource, monitoringPointResource,
} from './lab'
import {
  laboratoryResource, laboratoryGroupResource, elementResource,
  userResource, menuItemResource, testProfileResource,
} from './admin'
import { sampleTypeResource, sampleStateResource } from './sampleTypes' // [P48]
import { receivePointResource } from './receivePoints' // [P49]

// Marshrut meta.resource orqali topiladigan registr
export const RESOURCES = {
  equipment: equipmentResource,
  test_objects: testObjectResource,
  samples: sampleResource,
  water_orders: waterOrderResource,
  monitoring_points: monitoringPointResource,
  laboratories: laboratoryResource,
  laboratory_groups: laboratoryGroupResource,
  elements: elementResource,
  test_profiles: testProfileResource,
  sample_types: sampleTypeResource,
  sample_states: sampleStateResource,
  receive_points: receivePointResource,
  users: userResource,
  menu_items: menuItemResource,
}

export function getResource(key) {
  return RESOURCES[key] ?? null
}
