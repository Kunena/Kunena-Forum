package joomlasql;

import com.intellij.codeInsight.daemon.DaemonCodeAnalyzer;
import com.intellij.ide.util.PropertiesComponent;
import com.intellij.openapi.actionSystem.ActionUpdateThread;
import com.intellij.openapi.actionSystem.AnAction;
import com.intellij.openapi.actionSystem.AnActionEvent;
import com.intellij.openapi.project.Project;
import com.intellij.openapi.ui.Messages;
import com.intellij.psi.PsiManager;

/** Tools | Joomla Query Builder: Set Table Prefix: overrides the prefix read from configuration.php. */
public final class SetTablePrefixAction extends AnAction {

    @Override
    public void actionPerformed(AnActionEvent event) {
        Project project = event.getProject();

        if (project == null) {
            return;
        }

        PropertiesComponent properties = PropertiesComponent.getInstance(project);
        String value = Messages.showInputDialog(project,
            "Table prefix that replaces #__ (empty: read it from the configuration.php of the Joomla! settings).\n"
                + "Now used: " + TablePrefix.of(project),
            "Joomla Query Builder SQL", null, properties.getValue(TablePrefix.OVERRIDE_KEY, ""), null);

        if (value == null) {
            return;
        }

        properties.setValue(TablePrefix.OVERRIDE_KEY, value.trim(), "");
        PsiManager.getInstance(project).dropPsiCaches();
        DaemonCodeAnalyzer.getInstance(project).restart("Joomla table prefix changed");
    }

    @Override
    public void update(AnActionEvent event) {
        event.getPresentation().setEnabledAndVisible(event.getProject() != null);
    }

    @Override
    public ActionUpdateThread getActionUpdateThread() {
        return ActionUpdateThread.BGT;
    }
}
