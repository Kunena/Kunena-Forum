package joomlasql.script;

import com.intellij.extapi.psi.PsiFileBase;
import com.intellij.lang.ASTNode;
import com.intellij.lang.ParserDefinition;
import com.intellij.lang.PsiBuilder;
import com.intellij.lang.PsiParser;
import com.intellij.lexer.Lexer;
import com.intellij.lexer.LexerBase;
import com.intellij.openapi.fileTypes.FileType;
import com.intellij.openapi.project.Project;
import com.intellij.psi.FileViewProvider;
import com.intellij.psi.PsiElement;
import com.intellij.psi.PsiFile;
import com.intellij.psi.tree.IElementType;
import com.intellij.psi.tree.IFileElementType;
import com.intellij.psi.tree.ILeafElementType;
import com.intellij.psi.tree.TokenSet;

/** The trivial syntax of a Joomla SQL script: one token, the whole text. The SQL itself is injected. */
public final class ScriptParserDefinition implements ParserDefinition {

    static final IFileElementType FILE = new IFileElementType("JOOMLA_SQL_FILE", JoomlaSqlLanguage.INSTANCE);

    static final IElementType BODY = new BodyType();

    private static final class BodyType extends IElementType implements ILeafElementType {
        BodyType() {
            super("JOOMLA_SQL_BODY", JoomlaSqlLanguage.INSTANCE);
        }

        @Override
        public ASTNode createLeafNode(CharSequence text) {
            return new ScriptBody(this, text);
        }
    }

    public static final class ScriptFile extends PsiFileBase {
        ScriptFile(FileViewProvider viewProvider) {
            super(viewProvider, JoomlaSqlLanguage.INSTANCE);
        }

        @Override
        public FileType getFileType() {
            return getViewProvider().getFileType();
        }

        @Override
        public String toString() {
            return "Joomla SQL script";
        }
    }

    private static final class WholeTextLexer extends LexerBase {
        private CharSequence buffer = "";
        private int start;
        private int end;
        private boolean done;

        @Override
        public void start(CharSequence buffer, int startOffset, int endOffset, int initialState) {
            this.buffer = buffer;
            this.start = startOffset;
            this.end = endOffset;
            this.done = startOffset >= endOffset;
        }

        @Override
        public int getState() {
            return 0;
        }

        @Override
        public IElementType getTokenType() {
            return done ? null : BODY;
        }

        @Override
        public int getTokenStart() {
            return start;
        }

        @Override
        public int getTokenEnd() {
            return done ? start : end;
        }

        @Override
        public void advance() {
            start = end;
            done = true;
        }

        @Override
        public CharSequence getBufferSequence() {
            return buffer;
        }

        @Override
        public int getBufferEnd() {
            return end;
        }
    }

    @Override
    public Lexer createLexer(Project project) {
        return new WholeTextLexer();
    }

    @Override
    public PsiParser createParser(Project project) {
        return (root, builder) -> {
            PsiBuilder.Marker file = builder.mark();

            while (!builder.eof()) {
                builder.advanceLexer();
            }

            file.done(root);

            return builder.getTreeBuilt();
        };
    }

    @Override
    public IFileElementType getFileNodeType() {
        return FILE;
    }

    @Override
    public TokenSet getCommentTokens() {
        return TokenSet.EMPTY;
    }

    @Override
    public TokenSet getStringLiteralElements() {
        return TokenSet.EMPTY;
    }

    @Override
    public PsiElement createElement(ASTNode node) {
        throw new UnsupportedOperationException("A Joomla SQL script has no composite elements: " + node);
    }

    @Override
    public PsiFile createFile(FileViewProvider viewProvider) {
        return new ScriptFile(viewProvider);
    }
}
