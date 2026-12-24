import BestReport from './components/reports/BestReport.vue';
import ForecastReport from './components/reports/ForecastReport.vue';
import LossReport from './components/reports/LossReport.vue';
import StageTimesReport from './components/reports/StageTimesReport.vue';

/** To add a report: write its component in components/reports, add it here and name it in reports.tabs (messages). */
export const REPORTS = { forecast: ForecastReport, stages: StageTimesReport, losses: LossReport, best: BestReport };
