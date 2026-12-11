/**
 * OrangeHRM is a comprehensive Human Resource Management (HRM) System that captures
 * all the essential functionalities required for any enterprise.
 * Copyright (C) 2006 OrangeHRM Inc., http://www.orangehrm.com
 *
 * OrangeHRM is free software: you can redistribute it and/or modify it under the terms of
 * the GNU General Public License as published by the Free Software Foundation, either
 * version 3 of the License, or (at your option) any later version.
 *
 * OrangeHRM is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
 * without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with OrangeHRM.
 * If not, see <https://www.gnu.org/licenses/>.
 */

import PunchIn from './pages/PunchIn.vue';
import PunchOut from './pages/PunchOut.vue';
import EditAttendance from './pages/EditAttendance.vue';
import ViewMyAttendance from './pages/ViewMyAttendance.vue';
import AttendanceConfiguration from './pages/AttendanceConfiguration.vue';
import AttendanceSummaryReport from './pages/AttendanceSummaryReport.vue';
import ViewEmployeeAttendanceSummary from './pages/ViewEmployeeAttendanceSummary.vue';
import ViewEmployeeAttendanceDetailed from './pages/ViewEmployeeAttendanceDetailed.vue';
import BrazilWorkTimeReport from './pages/BrazilWorkTimeReport.vue';
import MobileAttendance from './pages/mobile/MobileAttendance.vue';
import GeofenceLocations from './pages/geofence/GeofenceLocations.vue';
import BrPunchPendencies from './pages/pendency/BrPunchPendencies.vue';
import BrPunchCorrections from './pages/pendency/BrPunchCorrections.vue';
import BrAccess from './pages/access/BrAccess.vue';
import AccessPublic from './pages/access/AccessPublic.vue';
import BrKiosk from './pages/access/BrKiosk.vue';
import BrKioskDevices from './pages/access/BrKioskDevices.vue';
import BrOnboarding from './pages/access/BrOnboarding.vue';
import BrEmployeeGeofence from './pages/pendency/BrEmployeeGeofence.vue';
import BrAnnouncements from './pages/inbox/BrAnnouncements.vue';
import BrAbsences from './pages/inbox/BrAbsences.vue';
import BrTimesheets from './pages/inbox/BrTimesheets.vue';
import BrMyForms from './pages/forms/BrMyForms.vue';
import BrForms from './pages/forms/BrForms.vue';
import BrFormBuilder from './pages/forms/BrFormBuilder.vue';
import BrFormResults from './pages/forms/BrFormResults.vue';
import AssessmentPublic from './pages/assessment/AssessmentPublic.vue';
import BrAssessments from './pages/assessment/BrAssessments.vue';
import BrAssessmentProfile from './pages/assessment/BrAssessmentProfile.vue';
import BrJobProfiles from './pages/jobfit/BrJobProfiles.vue';
import BrJobProfile from './pages/jobfit/BrJobProfile.vue';
import BrProfileCompare from './pages/jobfit/BrProfileCompare.vue';
import BrEscalas from './pages/escala/BrEscalas.vue';
import BrRegraPonto from './pages/escala/BrRegraPonto.vue';
import BrInconsistencias from './pages/escala/BrInconsistencias.vue';
import BrBancoHoras from './pages/escala/BrBancoHoras.vue';

export default {
  'attendance-punch-in': PunchIn,
  'attendance-punch-out': PunchOut,
  'edit-attendance': EditAttendance,
  'view-my-attendance': ViewMyAttendance,
  'attendance-configuration': AttendanceConfiguration,
  'attendance-summary-report': AttendanceSummaryReport,
  'view-employee-attendance-summary': ViewEmployeeAttendanceSummary,
  'view-employee-attendance-detailed': ViewEmployeeAttendanceDetailed,
  'brazil-work-time-report': BrazilWorkTimeReport,
  'mobile-attendance': MobileAttendance,
  'geofence-locations': GeofenceLocations,
  'br-punch-pendencies': BrPunchPendencies,
  'br-punch-corrections': BrPunchCorrections,
  'br-access': BrAccess,
  'br-access-public': AccessPublic,
  'br-kiosk': BrKiosk,
  'br-kiosk-devices': BrKioskDevices,
  'br-onboarding': BrOnboarding,
  'br-employee-geofence': BrEmployeeGeofence,
  'br-announcements': BrAnnouncements,
  'br-absences': BrAbsences,
  'br-escalas': BrEscalas,
  'br-regra-ponto': BrRegraPonto,
  'br-inconsistencias': BrInconsistencias,
  'br-banco-horas': BrBancoHoras,
  'br-timesheets': BrTimesheets,
  'br-my-forms': BrMyForms,
  'br-forms': BrForms,
  'br-form-builder': BrFormBuilder,
  'br-form-results': BrFormResults,
  'br-assessment-public': AssessmentPublic,
  'br-assessments': BrAssessments,
  'br-assessment-profile': BrAssessmentProfile,
  'br-job-profiles': BrJobProfiles,
  'br-job-profile': BrJobProfile,
  'br-profile-compare': BrProfileCompare,
};
